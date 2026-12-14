<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/sop_rag.php';

$user = require_login('../');
$pdo = get_pdo();
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'ask_rag') {
    $question = trim($_POST['question'] ?? $_GET['question'] ?? '');
    header('Content-Type: application/json; charset=utf-8');
    if ($question === '') {
        echo json_encode(['ok' => false, 'error' => 'Pertanyaan tidak boleh kosong.']);
        exit;
    }

    $result = query_sop_rag($pdo, $question, true, (int)($user['id_user'] ?? 0));

    $logStmt = $pdo->prepare(
        'INSERT INTO bot_logs (command_name, pesan_output, executed_by)
         VALUES ("/tanya_sop", :msg, :by)'
    );
    $logStmt->execute([
        'msg' => 'Q: "' . mb_substr($question, 0, 120) . '" -> Sumber: ' . $result['file_sumber'] . ' (Skor ' . $result['score'] . ')',
        'by'  => $user['id_user'],
    ]);

    echo json_encode([
        'ok'     => true,
        'result' => $result,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../verifikasi_izin.php');
}

verify_csrf();
require_admin_or_coach('../verifikasi_izin.php');

switch ($action) {
    case 'add_sop':
        $topik = trim($_POST['topik'] ?? '');
        $pasal = trim($_POST['pasal'] ?? 'Pasal Tambahan');
        $kataKunci = trim($_POST['kata_kunci'] ?? '');
        $isiSop = trim($_POST['isi_sop'] ?? '');
        $fileSumber = '';

        // Cek apakah ada file .md / .txt yang diunggah
        if (!empty($_FILES['sop_file']['name']) && $_FILES['sop_file']['error'] === UPLOAD_ERR_OK) {
            $origName = basename($_FILES['sop_file']['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (!in_array($ext, ['md', 'txt'], true)) {
                set_flash('error', 'Format Dokumen Ditolak', 'Untuk indexing otomatis ke folder knowledge_base/, gunakan format .md atau .txt.');
                redirect('../verifikasi_izin.php');
            }
            if (!is_dir(KB_DIR)) {
                mkdir(KB_DIR, 0775, true);
            }
            $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            move_uploaded_file($_FILES['sop_file']['tmp_name'], KB_DIR . DIRECTORY_SEPARATOR . $safeName);
            $fileSumber = $safeName;
            if ($isiSop === '') {
                $isiSop = trim((string)file_get_contents(KB_DIR . DIRECTORY_SEPARATOR . $safeName));
            }
            if ($topik === '') {
                $topik = pathinfo($safeName, PATHINFO_FILENAME);
            }
        }

        if ($topik === '' || $isiSop === '') {
            set_flash('error', 'Data SOP Belum Lengkap', 'Judul topik dan isi aturan SOP wajib diisi.');
            redirect('../verifikasi_izin.php');
        }

        if ($fileSumber === '') {
            if (!is_dir(KB_DIR)) {
                mkdir(KB_DIR, 0775, true);
            }
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $topik));
            $fileSumber = date('YmdHis') . '_' . trim($slug, '_') . '.md';
            $mdContent = "# {$topik} ({$pasal})\n\nKata Kunci: {$kataKunci}\n\n{$isiSop}\n";
            file_put_contents(KB_DIR . DIRECTORY_SEPARATOR . $fileSumber, $mdContent);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO knowledge_sop (id_dokumen, topik, pasal, kata_kunci, isi_sop, file_sumber)
             VALUES (:id, :topik, :pasal, :kk, :isi, :file)'
        );
        $stmt->execute([
            'id'    => generate_id('SOP'),
            'topik' => $topik,
            'pasal' => $pasal,
            'kk'    => $kataKunci,
            'isi'   => $isiSop,
            'file'  => $fileSumber,
        ]);

        set_flash('success', 'Dokumen SOP Ditambahkan', 'Aturan "' . $topik . '" tersimpan di MySQL & folder knowledge_base/.');
        redirect('../verifikasi_izin.php');

    case 'edit_sop':
        $idDok = trim($_POST['id_dokumen'] ?? '');
        $topik = trim($_POST['topik'] ?? '');
        $pasal = trim($_POST['pasal'] ?? '');
        $kataKunci = trim($_POST['kata_kunci'] ?? '');
        $isiSop = trim($_POST['isi_sop'] ?? '');

        if ($idDok === '' || $topik === '' || $isiSop === '') {
            set_flash('error', 'Input Tidak Lengkap', 'Topik dan isi SOP tidak boleh kosong.');
            redirect('../verifikasi_izin.php');
        }

        $upd = $pdo->prepare(
            'UPDATE knowledge_sop SET topik = :topik, pasal = :pasal, kata_kunci = :kk, isi_sop = :isi WHERE id_dokumen = :id'
        );
        $upd->execute([
            'topik' => $topik,
            'pasal' => $pasal,
            'kk'    => $kataKunci,
            'isi'   => $isiSop,
            'id'    => $idDok,
        ]);

        set_flash('success', 'Dokumen SOP Diperbarui', 'Perubahan aturan SOP berhasil disimpan dan siap dijawab oleh simulator.');
        redirect('../verifikasi_izin.php');

    case 'sync_kb':
        $count = sync_knowledge_base_folder($pdo);
        set_flash('success', 'Sinkronisasi knowledge_base/ Selesai', $count . ' dokumen baru dari folder knowledge_base/ berhasil diindeks ke database.');
        redirect('../verifikasi_izin.php');

    case 'delete':
        $idDok = trim($_POST['id'] ?? '');
        if ($idDok !== '') {
            $del = $pdo->prepare('DELETE FROM knowledge_sop WHERE id_dokumen = :id');
            $del->execute(['id' => $idDok]);
            set_flash('success', 'Dokumen SOP Dihapus', 'Dokumen aturan SOP telah dihapus dari basis pengetahuan.');
        }
        redirect('../verifikasi_izin.php');

    default:
        set_flash('error', 'Aksi Tidak Dikenal', 'Permintaan aksi SOP tidak valid.');
        redirect('../verifikasi_izin.php');
}
