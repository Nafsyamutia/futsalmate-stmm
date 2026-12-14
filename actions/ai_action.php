<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/gemini_service.php';

$user = require_login('../');
$pdo = get_pdo();
$userId = (int)($user['id_user'] ?? 0);
$action = $_POST['action'] ?? $_GET['action'] ?? '';

function json_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function verify_ajax_csrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        json_out(['ok' => false, 'error' => 'Token keamanan (CSRF) tidak valid. Muat ulang halaman.'], 403);
    }
}

// ----------------------------------------------------------------------------
// GET Endpoints
// ----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'list_conversations') {
        $stmt = $pdo->prepare(
            'SELECT id_conv, title, updated_at FROM ai_conversations WHERE id_user = :uid ORDER BY updated_at DESC LIMIT 25'
        );
        $stmt->execute(['uid' => $userId]);
        json_out(['ok' => true, 'conversations' => $stmt->fetchAll()]);
    }

    if ($action === 'get_conversation') {
        $convId = trim((string)($_GET['conv_id'] ?? ''));
        $stmtC = $pdo->prepare('SELECT * FROM ai_conversations WHERE id_conv = :id AND id_user = :uid LIMIT 1');
        $stmtC->execute(['id' => $convId, 'uid' => $userId]);
        $conv = $stmtC->fetch();
        if (!$conv) {
            json_out(['ok' => false, 'error' => 'Percakapan tidak ditemukan atau akses ditolak.'], 404);
        }
        $stmtM = $pdo->prepare(
            'SELECT id_msg, role, content, model, tokens_used, created_at FROM ai_messages WHERE id_conv = :id ORDER BY id_msg ASC'
        );
        $stmtM->execute(['id' => $convId]);
        json_out(['ok' => true, 'conversation' => $conv, 'messages' => $stmtM->fetchAll()]);
    }

    if ($action === 'monitoring_stats') {
        if (!is_admin_or_coach()) {
            json_out(['ok' => false, 'error' => 'Akses monitoring hanya untuk Admin/Pelatih.'], 403);
        }
        json_out(['ok' => true, 'stats' => get_ai_monitoring_stats($pdo)]);
    }

    if ($action === 'stream_chat') {
        // Streaming SSE untuk respons real-time chatbot
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');

        $convId = trim((string)($_GET['conv_id'] ?? ''));
        $prompt = trim((string)($_GET['prompt'] ?? ''));
        $regenerate = (int)($_GET['regenerate'] ?? 0) === 1;

        if ($prompt === '' && !$regenerate) {
            echo "data: " . json_encode(['error' => 'Pesan tidak boleh kosong.']) . "\n\n";
            exit;
        }

        if ($convId === '') {
            $convId = generate_id('CONV');
            $title = mb_substr($prompt, 0, 60) ?: 'Obrolan FutsalMate AI';
            $insC = $pdo->prepare('INSERT INTO ai_conversations (id_conv, id_user, feature, title) VALUES (:id, :uid, "assistant", :t)');
            $insC->execute(['id' => $convId, 'uid' => $userId, 't' => $title]);
        } else {
            $chk = $pdo->prepare('SELECT id_conv FROM ai_conversations WHERE id_conv = :id AND id_user = :uid');
            $chk->execute(['id' => $convId, 'uid' => $userId]);
            if (!$chk->fetch()) {
                echo "data: " . json_encode(['error' => 'Akses percakapan ditolak.']) . "\n\n";
                exit;
            }
        }

        if ($regenerate) {
            $lastUser = $pdo->prepare('SELECT content FROM ai_messages WHERE id_conv = :id AND role = "user" ORDER BY id_msg DESC LIMIT 1');
            $lastUser->execute(['id' => $convId]);
            $uRow = $lastUser->fetch();
            if (!$uRow) {
                echo "data: " . json_encode(['error' => 'Belum ada pesan untuk diregenerasi.']) . "\n\n";
                exit;
            }
            $prompt = $uRow['content'];
            $lastMsg = $pdo->prepare('SELECT id_msg, role FROM ai_messages WHERE id_conv = :id ORDER BY id_msg DESC LIMIT 1');
            $lastMsg->execute(['id' => $convId]);
            $lm = $lastMsg->fetch();
            if ($lm && $lm['role'] === 'model') {
                $pdo->prepare('DELETE FROM ai_messages WHERE id_msg = :mid')->execute(['mid' => $lm['id_msg']]);
            }
        } else {
            $insU = $pdo->prepare('INSERT INTO ai_messages (id_conv, role, content) VALUES (:id, "user", :c)');
            $insU->execute(['id' => $convId, 'c' => $prompt]);
        }

        $histStmt = $pdo->prepare('SELECT role, content FROM ai_messages WHERE id_conv = :id ORDER BY id_msg ASC');
        $histStmt->execute(['id' => $convId]);
        $history = $histStmt->fetchAll();
        if (count($history) > 0) {
            array_pop($history); // prompt terakhir dikirim eksplisit
        }

        $res = run_futsal_ai_feature($pdo, $user, 'assistant', [
            'prompt'  => $prompt,
            'history' => $history,
        ]);

        $fullText = $res['text'] ?? ($res['error'] ?? 'Terjadi kesalahan.');
        $insM = $pdo->prepare('INSERT INTO ai_messages (id_conv, role, content, model, tokens_used) VALUES (:id, "model", :c, :m, :t)');
        $insM->execute([
            'id' => $convId,
            'c'  => $fullText,
            'm'  => $res['model'] ?? gemini_select_model('assistant'),
            't'  => (int)($res['tokens'] ?? 0),
        ]);
        $pdo->prepare('UPDATE ai_conversations SET updated_at = NOW() WHERE id_conv = :id')->execute(['id' => $convId]);

        echo "data: " . json_encode(['meta' => ['conv_id' => $convId, 'mode' => $res['mode'] ?? 'fallback', 'model' => $res['model'] ?? '', 'warn' => $res['warn'] ?? null]]) . "\n\n";
        @ob_flush();
        @flush();

        // Stream respons per kata/frasa agar UX terasa responsif & live
        $chunks = preg_split('/(\s+)/u', $fullText, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$fullText];
        $buffer = '';
        foreach ($chunks as $i => $piece) {
            $buffer .= $piece;
            if (strlen($buffer) >= 18 || $i === count($chunks) - 1) {
                echo "data: " . json_encode(['delta' => $buffer], JSON_UNESCAPED_UNICODE) . "\n\n";
                $buffer = '';
                @ob_flush();
                @flush();
                usleep(16000);
            }
        }

        echo "data: " . json_encode(['done' => true, 'conv_id' => $convId, 'ms' => $res['ms'] ?? 0, 'tokens' => $res['tokens'] ?? 0]) . "\n\n";
        @ob_flush();
        @flush();
        exit;
    }

    json_out(['ok' => false, 'error' => 'Aksi GET tidak dikenal.'], 400);
}

// ----------------------------------------------------------------------------
// POST Endpoints
// ----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

verify_ajax_csrf();

switch ($action) {
    case 'ask_chat':
        $convId = trim((string)($_POST['conv_id'] ?? ''));
        $prompt = trim((string)($_POST['prompt'] ?? ''));
        $regenerate = !empty($_POST['regenerate']);

        if ($prompt === '' && !$regenerate) {
            json_out(['ok' => false, 'error' => 'Pesan pertanyaan wajib diisi.'], 422);
        }

        if ($convId === '') {
            $convId = generate_id('CONV');
            $title = mb_substr($prompt, 0, 60) ?: 'Obrolan FutsalMate AI';
            $pdo->prepare('INSERT INTO ai_conversations (id_conv, id_user, feature, title) VALUES (:id, :uid, "assistant", :t)')
                ->execute(['id' => $convId, 'uid' => $userId, 't' => $title]);
        } else {
            $chk = $pdo->prepare('SELECT id_conv FROM ai_conversations WHERE id_conv = :id AND id_user = :uid');
            $chk->execute(['id' => $convId, 'uid' => $userId]);
            if (!$chk->fetch()) {
                json_out(['ok' => false, 'error' => 'Percakapan tidak ditemukan atau akses ditolak.'], 403);
            }
        }

        if ($regenerate) {
            $lastUser = $pdo->prepare('SELECT content FROM ai_messages WHERE id_conv = :id AND role = "user" ORDER BY id_msg DESC LIMIT 1');
            $lastUser->execute(['id' => $convId]);
            $uRow = $lastUser->fetch();
            if (!$uRow) {
                json_out(['ok' => false, 'error' => 'Belum ada pesan untuk diregenerasi.'], 422);
            }
            $prompt = $uRow['content'];
            $lastMsg = $pdo->prepare('SELECT id_msg, role FROM ai_messages WHERE id_conv = :id ORDER BY id_msg DESC LIMIT 1');
            $lastMsg->execute(['id' => $convId]);
            $lm = $lastMsg->fetch();
            if ($lm && $lm['role'] === 'model') {
                $pdo->prepare('DELETE FROM ai_messages WHERE id_msg = :mid')->execute(['mid' => $lm['id_msg']]);
            }
        } else {
            $pdo->prepare('INSERT INTO ai_messages (id_conv, role, content) VALUES (:id, "user", :c)')
                ->execute(['id' => $convId, 'c' => $prompt]);
        }

        $histStmt = $pdo->prepare('SELECT role, content FROM ai_messages WHERE id_conv = :id ORDER BY id_msg ASC');
        $histStmt->execute(['id' => $convId]);
        $history = $histStmt->fetchAll();
        if (count($history) > 0) {
            array_pop($history);
        }

        $res = run_futsal_ai_feature($pdo, $user, 'assistant', [
            'prompt'  => $prompt,
            'history' => $history,
        ]);

        if (!$res['ok']) {
            json_out($res, 403);
        }

        $pdo->prepare('INSERT INTO ai_messages (id_conv, role, content, model, tokens_used) VALUES (:id, "model", :c, :m, :t)')
            ->execute([
                'id' => $convId,
                'c'  => $res['text'],
                'm'  => $res['model'],
                't'  => (int)($res['tokens'] ?? 0),
            ]);
        $pdo->prepare('UPDATE ai_conversations SET updated_at = NOW() WHERE id_conv = :id')->execute(['id' => $convId]);

        json_out([
            'ok'      => true,
            'conv_id' => $convId,
            'reply'   => $res['text'],
            'mode'    => $res['mode'],
            'model'   => $res['model'],
            'ms'      => $res['ms'],
            'tokens'  => $res['tokens'],
            'warn'    => $res['warn'] ?? null,
        ]);

    case 'delete_conversation':
        $convId = trim((string)($_POST['conv_id'] ?? ''));
        $pdo->prepare('DELETE FROM ai_conversations WHERE id_conv = :id AND id_user = :uid')
            ->execute(['id' => $convId, 'uid' => $userId]);
        json_out(['ok' => true]);

    case 'run_feature':
        $feature = trim((string)($_POST['feature'] ?? ''));
        $allowed = ['player_analysis', 'team_analysis', 'match_assistant', 'training_assistant', 'recommendation_engine', 'content_generator'];
        if (!in_array($feature, $allowed, true)) {
            json_out(['ok' => false, 'error' => 'Fitur AI tidak dikenali.'], 422);
        }

        if ($feature === 'content_generator' && !is_admin_or_coach()) {
            json_out(['ok' => false, 'error' => 'Generator konten resmi hanya dapat diakses oleh Pengurus atau Pelatih.'], 403);
        }

        $input = [
            'telegram_user_id' => (int)($_POST['telegram_user_id'] ?? ($user['telegram_user_id'] ?? 0)),
            'id_sesi'          => trim((string)($_POST['id_sesi'] ?? '')),
            'target_posisi'    => trim((string)($_POST['target_posisi'] ?? 'Semua Posisi')),
            'goal'             => trim((string)($_POST['goal'] ?? '')),
            'content_type'     => trim((string)($_POST['content_type'] ?? 'Pengumuman Kegiatan')),
            'brief'            => trim((string)($_POST['brief'] ?? '')),
        ];

        $res = run_futsal_ai_feature($pdo, $user, $feature, $input);
        if (!$res['ok']) {
            json_out($res, 403);
        }
        unset($res['facts']); // Kirim output ringkas tanpa dump seluruh tabel mentah
        json_out($res);

    case 'test_connection':
        if (!is_admin_or_coach()) {
            json_out(['ok' => false, 'error' => 'Hanya Admin atau Pelatih yang dapat menguji koneksi API.'], 403);
        }
        $ping = gemini_call_api(
            $pdo,
            $userId,
            'connection_test',
            [['role' => 'user', 'parts' => [['text' => 'Balas singkat dengan kata: TERHUBUNG']]]],
            'Kamu adalah health check endpoint. Balas singkat.',
            ['temperature' => 0.0, 'max_tokens' => 24]
        );
        json_out([
            'ok'         => true,
            'configured' => gemini_is_configured(),
            'connected'  => $ping['ok'],
            'model'      => $ping['model'] ?? gemini_select_model('assistant'),
            'ms'         => $ping['ms'] ?? 0,
            'tokens'     => $ping['total_tok'] ?? 0,
            'reply'      => $ping['text'] ?? null,
            'error'      => $ping['error'] ?? null,
        ]);

    default:
        json_out(['ok' => false, 'error' => 'Aksi POST AI tidak dikenal.'], 400);
}
