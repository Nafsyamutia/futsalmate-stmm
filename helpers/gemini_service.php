<?php
declare(strict_types=1);

require_once __DIR__ . '/schedule_optimizer.php';

/**
 * Layanan Terpusat Google Gemini API untuk FutsalMate STMM.
 * Menangani koneksi, rate limiting, token tracking, role-scoped DB grounding,
 * riwayat percakapan, streaming, monitoring, dan fallback aman.
 */

function gemini_is_configured(): bool
{
    return defined('GEMINI_API_KEY') && is_valid_api_secret((string)GEMINI_API_KEY);
}

function gemini_sanitize_error(string $message): string
{
    $clean = preg_replace('/([?&]key=)[^&\s]+/i', '$1[REDACTED]', $message) ?? $message;
    $clean = preg_replace('/\b(AIza|AQ\.)[A-Za-z0-9\-_\.]{10,}\b/', '[REDACTED_KEY]', $clean) ?? $clean;
    if (defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '') {
        $clean = str_replace(GEMINI_API_KEY, '[REDACTED_KEY]', $clean);
    }
    return mb_substr(trim($clean), 0, 240);
}

function gemini_log_usage(
    PDO $pdo,
    ?int $userId,
    string $feature,
    string $model,
    string $status,
    int $httpCode = 0,
    int $elapsedMs = 0,
    int $promptTokens = 0,
    int $candidatesTokens = 0,
    int $totalTokens = 0,
    ?string $errorMessage = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO ai_usage_logs
             (id_user, feature, model, status, http_code, response_time_ms, prompt_tokens, candidates_tokens, total_tokens, error_message)
             VALUES (:uid, :feat, :model, :st, :hc, :ms, :pt, :ct, :tt, :err)'
        );
        $stmt->execute([
            'uid'   => $userId,
            'feat'  => mb_substr($feature, 0, 50),
            'model' => mb_substr($model, 0, 80),
            'st'    => $status,
            'hc'    => $httpCode,
            'ms'    => max(0, $elapsedMs),
            'pt'    => max(0, $promptTokens),
            'ct'    => max(0, $candidatesTokens),
            'tt'    => max(0, $totalTokens),
            'err'   => $errorMessage !== null ? gemini_sanitize_error($errorMessage) : null,
        ]);
    } catch (Throwable $e) {
        // Jangan gagalkan request utama bila pencatatan log gagal
    }
}

function gemini_check_rate_limit(PDO $pdo, int $userId): array
{
    $limitPerMin = defined('GEMINI_RATE_LIMIT_PER_MIN') ? (int)GEMINI_RATE_LIMIT_PER_MIN : 20;
    $dailyBudget = defined('GEMINI_DAILY_TOKEN_BUDGET') ? (int)GEMINI_DAILY_TOKEN_BUDGET : 100000;

    $stmtMin = $pdo->prepare(
        "SELECT COUNT(*) FROM ai_usage_logs
         WHERE id_user = :uid AND status IN ('success','error')
           AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)"
    );
    $stmtMin->execute(['uid' => $userId]);
    $reqLastMin = (int)$stmtMin->fetchColumn();

    if ($reqLastMin >= $limitPerMin) {
        return [
            'allowed' => false,
            'reason'  => "Batas rate limit tercapai ({$limitPerMin} request/menit). Silakan tunggu sebentar.",
            'req_min' => $reqLastMin,
            'limit'   => $limitPerMin,
        ];
    }

    $tokensToday = (int)$pdo->query(
        "SELECT COALESCE(SUM(total_tokens), 0) FROM ai_usage_logs WHERE DATE(created_at) = CURDATE()"
    )->fetchColumn();

    if ($tokensToday >= $dailyBudget) {
        return [
            'allowed'      => false,
            'reason'       => "Batas anggaran token harian ({$dailyBudget} tokens) telah tercapai.",
            'tokens_today' => $tokensToday,
            'budget'       => $dailyBudget,
        ];
    }

    return [
        'allowed'      => true,
        'req_min'      => $reqLastMin,
        'limit'        => $limitPerMin,
        'tokens_today' => $tokensToday,
        'budget'       => $dailyBudget,
    ];
}

function gemini_select_model(string $feature): string
{
    return defined('GEMINI_MODEL') && GEMINI_MODEL !== '' ? GEMINI_MODEL : 'gemini-2.5-flash';
}

function gemini_build_endpoint_url(string $model, bool $stream = false): string
{
    $base = rtrim(defined('GEMINI_ENDPOINT') ? GEMINI_ENDPOINT : 'https://generativelanguage.googleapis.com/v1beta/models', '/');
    $action = $stream ? 'streamGenerateContent?alt=sse' : 'generateContent';
    return "{$base}/{$model}:{$action}";
}

function gemini_call_api(
    PDO $pdo,
    int $userId,
    string $feature,
    array $contents,
    string $systemInstruction = '',
    array $options = []
): array {
    $model = (string)($options['model'] ?? gemini_select_model($feature));
    $start = microtime(true);

    if (!gemini_is_configured()) {
        $ms = (int)round((microtime(true) - $start) * 1000);
        gemini_log_usage($pdo, $userId, $feature, $model, 'unconfigured', 0, $ms, 0, 0, 0, 'GEMINI_API_KEY belum dikonfigurasi di .env');
        return [
            'ok'     => false,
            'code'   => 'UNCONFIGURED',
            'model'  => $model,
            'ms'     => $ms,
            'error'  => 'API Key Google Gemini belum dikonfigurasi pada file .env.',
        ];
    }

    $rate = gemini_check_rate_limit($pdo, $userId);
    if (!$rate['allowed']) {
        $ms = (int)round((microtime(true) - $start) * 1000);
        gemini_log_usage($pdo, $userId, $feature, $model, 'rate_limited', 429, $ms, 0, 0, 0, $rate['reason']);
        return [
            'ok'    => false,
            'code'  => 'RATE_LIMITED',
            'model' => $model,
            'ms'    => $ms,
            'error' => $rate['reason'],
        ];
    }

    if (!function_exists('curl_init')) {
        $ms = (int)round((microtime(true) - $start) * 1000);
        gemini_log_usage($pdo, $userId, $feature, $model, 'error', 0, $ms, 0, 0, 0, 'Ekstensi PHP cURL tidak aktif.');
        return [
            'ok'    => false,
            'code'  => 'CURL_MISSING',
            'model' => $model,
            'ms'    => $ms,
            'error' => 'Ekstensi PHP cURL tidak aktif di server.',
        ];
    }

    $body = [
        'contents' => $contents,
        'generationConfig' => [
            'temperature'     => (float)($options['temperature'] ?? 0.3),
            'maxOutputTokens' => (int)($options['max_tokens'] ?? 900),
        ],
    ];
    if ($systemInstruction !== '') {
        $body['systemInstruction'] = [
            'parts' => [['text' => $systemInstruction]],
        ];
    }

    $timeout = defined('GEMINI_TIMEOUT_SECONDS') ? (int)GEMINI_TIMEOUT_SECONDS : 12;
    $url = gemini_build_endpoint_url($model, false);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . GEMINI_API_KEY,
        ],
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $resp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ms = max(1, (int)round((microtime(true) - $start) * 1000));

    if ($resp === false || $curlErr !== '') {
        $errMsg = gemini_sanitize_error('Koneksi ke Gemini API gagal: ' . $curlErr);
        gemini_log_usage($pdo, $userId, $feature, $model, 'error', $httpCode, $ms, 0, 0, 0, $errMsg);
        return [
            'ok'    => false,
            'code'  => 'NETWORK_ERROR',
            'model' => $model,
            'ms'    => $ms,
            'error' => 'Server AI tidak dapat dihubungi saat ini.',
        ];
    }

    $json = json_decode($resp, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $rawErr = (string)($json['error']['message'] ?? "HTTP {$httpCode}");
        $safeErr = gemini_sanitize_error($rawErr);
        gemini_log_usage($pdo, $userId, $feature, $model, 'error', $httpCode, $ms, 0, 0, 0, $safeErr);
        return [
            'ok'        => false,
            'code'      => 'API_ERROR',
            'http_code' => $httpCode,
            'model'     => $model,
            'ms'        => $ms,
            'error'     => 'Permintaan ke Gemini API ditolak (' . $httpCode . '): ' . $safeErr,
        ];
    }

    $text = '';
    $parts = $json['candidates'][0]['content']['parts'] ?? [];
    foreach ($parts as $part) {
        if (!empty($part['text'])) {
            $text .= $part['text'];
        }
    }
    $text = trim($text);
    $usage = $json['usageMetadata'] ?? [];
    $pt = (int)($usage['promptTokenCount'] ?? 0);
    $ct = (int)($usage['candidatesTokenCount'] ?? 0);
    $tt = (int)($usage['totalTokenCount'] ?? ($pt + $ct));

    if ($text === '') {
        gemini_log_usage($pdo, $userId, $feature, $model, 'error', $httpCode, $ms, $pt, $ct, $tt, 'Respons kandidat Gemini kosong.');
        return [
            'ok'    => false,
            'code'  => 'EMPTY_RESPONSE',
            'model' => $model,
            'ms'    => $ms,
            'error' => 'Model AI tidak mengembalikan teks jawaban.',
        ];
    }

    gemini_log_usage($pdo, $userId, $feature, $model, 'success', $httpCode, $ms, $pt, $ct, $tt, null);

    return [
        'ok'          => true,
        'text'        => $text,
        'model'       => $model,
        'ms'          => $ms,
        'prompt_tok'  => $pt,
        'cand_tok'    => $ct,
        'total_tok'   => $tt,
    ];
}

/**
 * Mengumpulkan fakta nyata dari database MySQL FutsalMate STMM sesuai role pengguna.
 */
function build_futsal_db_context(PDO $pdo, array $user, string $feature, array $params = []): array
{
    $isStaff = in_array($user['role'] ?? '', ['Admin_Pengurus', 'Pelatih'], true);
    $selfUid = (int)($user['telegram_user_id'] ?? 0);

    $totalSesiSelesai = max(1, (int)$pdo->query(
        "SELECT COUNT(*) FROM sesi_latihan WHERE status_sesi IN ('Selesai','Aktif')"
    )->fetchColumn());

    $sessions = $pdo->query(
        "SELECT id_sesi, kode_sesi, judul_sesi, tanggal, jam_mulai, jam_selesai, nama_lapangan, pelatih_nama, status_sesi, radius_toleransi_meter,
                (SELECT COUNT(*) FROM presensi p WHERE p.id_sesi = s.id_sesi AND p.status IN ('Hadir','Terlambat')) AS jml_hadir,
                (SELECT COUNT(*) FROM presensi p WHERE p.id_sesi = s.id_sesi AND p.status = 'Izin') AS jml_izin,
                (SELECT COUNT(*) FROM presensi p WHERE p.id_sesi = s.id_sesi AND p.status = 'Tanpa_Keterangan') AS jml_alpha
         FROM sesi_latihan s
         ORDER BY FIELD(s.status_sesi, 'Aktif', 'Terjadwal', 'Selesai'), s.tanggal DESC
         LIMIT 8"
    )->fetchAll();

    // Query statistik anggota (dibatasi jika user bukan Admin/Pelatih)
    $athleteSql = "SELECT a.telegram_user_id, a.nama_lengkap, a.nim, a.prodi, a.semester, a.posisi, a.is_kapten, a.role,
            SUM(CASE WHEN p.status = 'Hadir' THEN 1 ELSE 0 END) AS jml_hadir,
            SUM(CASE WHEN p.status = 'Terlambat' THEN 1 ELSE 0 END) AS jml_telat,
            SUM(CASE WHEN p.status = 'Izin' AND p.status_verifikasi_izin = 'Disetujui' THEN 1 ELSE 0 END) AS jml_izin,
            SUM(CASE WHEN p.status = 'Tanpa_Keterangan' THEN 1 ELSE 0 END) AS jml_alpha,
            ROUND(AVG(CASE WHEN p.jarak_gps_meter IS NOT NULL AND p.jarak_gps_meter <= 100 THEN p.jarak_gps_meter END), 1) AS avg_gps
     FROM anggota a
     LEFT JOIN presensi p ON p.telegram_user_id = a.telegram_user_id
     WHERE a.role != 'Pelatih'";
    if (!$isStaff) {
        $athleteSql .= ' AND a.telegram_user_id = :self_uid';
    }
    $athleteSql .= ' GROUP BY a.telegram_user_id ORDER BY a.nama_lengkap ASC';

    $stmtAth = $pdo->prepare($athleteSql);
    if (!$isStaff) {
        $stmtAth->execute(['self_uid' => $selfUid]);
    } else {
        $stmtAth->execute();
    }
    $rawAthletes = $stmtAth->fetchAll();

    $athletes = [];
    $posCounts = [];
    $eligibleCount = 0;

    foreach ($rawAthletes as $a) {
        $efektif = (float)$a['jml_hadir'] + (float)$a['jml_telat'] + ((float)$a['jml_izin'] * 0.75);
        $pct = min(100.0, round(($efektif / $totalSesiSelesai) * 100, 1));
        $eligible = ($pct >= 80.0 && (int)$a['jml_alpha'] <= 2);
        if ($eligible) {
            $eligibleCount++;
        }
        $pos = $a['posisi'] ?: 'Flank';
        $posCounts[$pos] = ($posCounts[$pos] ?? 0) + 1;

        $a['pct'] = $pct;
        $a['eligible'] = $eligible;
        $athletes[] = $a;
    }

    // Cek target pemain jika feature = player_analysis
    $targetUid = (int)($params['telegram_user_id'] ?? $selfUid);
    if (!$isStaff && $targetUid !== $selfUid) {
        return ['forbidden' => true, 'error' => 'Anggota hanya diizinkan menganalisis data pribadi sendiri.'];
    }

    $targetAthlete = null;
    foreach ($athletes as $a) {
        if ((int)$a['telegram_user_id'] === $targetUid) {
            $targetAthlete = $a;
            break;
        }
    }
    if ($targetAthlete === null && count($athletes) > 0) {
        $targetAthlete = $athletes[0];
    }

    // Jadwal kuliah target (jika ada)
    $scheduleInfo = [];
    if ($targetAthlete) {
        $jStmt = $pdo->prepare(
            'SELECT hari, jam_mulai, jam_selesai, mata_kuliah, ruang FROM jadwal_kuliah WHERE telegram_user_id = :uid ORDER BY FIELD(hari,"Senin","Selasa","Rabu","Kamis","Jumat","Sabtu"), jam_mulai'
        );
        $jStmt->execute(['uid' => (int)$targetAthlete['telegram_user_id']]);
        $scheduleInfo = $jStmt->fetchAll();
    }

    // Ringkasan tim agregat (aman untuk semua role)
    $teamTotal = (int)$pdo->query("SELECT COUNT(*) FROM anggota WHERE role != 'Pelatih'")->fetchColumn();
    $teamPosRows = $pdo->query("SELECT posisi, COUNT(*) AS c FROM anggota WHERE role != 'Pelatih' GROUP BY posisi")->fetchAll();
    $teamPosMap = [];
    foreach ($teamPosRows as $pr) {
        $teamPosMap[$pr['posisi']] = (int)$pr['c'];
    }

    $matrix = compute_schedule_matrix($pdo, 30);
    $topSlots = array_slice($matrix['recommendations'] ?? [], 0, 3);

    $sopList = $pdo->query('SELECT topik, pasal, isi_sop FROM knowledge_sop ORDER BY updated_at DESC LIMIT 6')->fetchAll();

    // Sesi pilihan untuk match/training assistant
    $targetSesiId = trim((string)($params['id_sesi'] ?? ''));
    $selectedSesi = $sessions[0] ?? null;
    foreach ($sessions as $s) {
        if ($targetSesiId !== '' && $s['id_sesi'] === $targetSesiId) {
            $selectedSesi = $s;
            break;
        }
    }

    $facts = [
        'forbidden'          => false,
        'is_staff'           => $isStaff,
        'user_name'          => $user['nama_tampilan'] ?? 'Pengguna',
        'user_role'          => $user['role'] ?? 'Anggota_Umum',
        'total_sesi'         => $totalSesiSelesai,
        'team_total'         => $teamTotal,
        'team_positions'     => $teamPosMap,
        'eligible_count'     => $eligibleCount,
        'athletes'           => $athletes,
        'target_athlete'     => $targetAthlete,
        'target_schedule'    => $scheduleInfo,
        'sessions'           => $sessions,
        'selected_sesi'      => $selectedSesi,
        'top_siakad_slots'   => $topSlots,
        'sop_docs'           => $sopList,
    ];

    // Susun teks ringkas faktual untuk Gemini
    $lines = [];
    $lines[] = "PROFIL PENGGUNA AKTIF: {$facts['user_name']} (Role: {$facts['user_role']})";
    $lines[] = "TIM UKM FUTSAL STMM: Total {$teamTotal} atlet non-pelatih. Total sesi terlaksana/aktif: {$totalSesiSelesai}.";
    $lines[] = "Komposisi Posisi Tim: " . json_encode($teamPosMap, JSON_UNESCAPED_UNICODE);

    if ($selectedSesi) {
        $lines[] = "SESI TERPILIH: {$selectedSesi['kode_sesi']} - {$selectedSesi['judul_sesi']} | Tgl {$selectedSesi['tanggal']} {$selectedSesi['jam_mulai']}-{$selectedSesi['jam_selesai']} | Lokasi: {$selectedSesi['nama_lapangan']} | Pelatih: {$selectedSesi['pelatih_nama']} | Status: {$selectedSesi['status_sesi']} | Hadir: {$selectedSesi['jml_hadir']}, Izin: {$selectedSesi['jml_izin']}, Alpha: {$selectedSesi['jml_alpha']}.";
    }

    if ($isStaff) {
        $lines[] = "RINGKASAN KEHADIRAN SKOR ATLET ({$eligibleCount}/" . count($athletes) . " Eligible Turnamen >=80% & Alpha <=2):";
        foreach (array_slice($athletes, 0, 18) as $a) {
            $st = $a['eligible'] ? 'ELIGIBLE' : 'EVALUASI';
            $gps = $a['avg_gps'] !== null ? $a['avg_gps'] . 'm' : '-';
            $lines[] = "- {$a['nama_lengkap']} (NIM {$a['nim']}, {$a['prodi']}, Sem {$a['semester']}, {$a['posisi']}): H={$a['jml_hadir']}, T={$a['jml_telat']}, I={$a['jml_izin']}, A={$a['jml_alpha']}, Kelayakan={$a['pct']}%, AvgGPS={$gps}, Status={$st}";
        }
    } elseif ($targetAthlete) {
        $gps = $targetAthlete['avg_gps'] !== null ? $targetAthlete['avg_gps'] . 'm' : '-';
        $lines[] = "DATA PRIBADI ATLET LOGIN: {$targetAthlete['nama_lengkap']} ({$targetAthlete['posisi']}, {$targetAthlete['prodi']}): H={$targetAthlete['jml_hadir']}, T={$targetAthlete['jml_telat']}, I={$targetAthlete['jml_izin']}, A={$targetAthlete['jml_alpha']}, Kelayakan={$targetAthlete['pct']}%, AvgGPS={$gps}.";
    }

    if ($feature === 'player_analysis' && $targetAthlete) {
        $lines[] = "DETAIL TARGET PEMAIN: {$targetAthlete['nama_lengkap']} | NIM {$targetAthlete['nim']} | Prodi {$targetAthlete['prodi']} Sem {$targetAthlete['semester']} | Posisi {$targetAthlete['posisi']} | Kapten: " . ($targetAthlete['is_kapten'] ? 'Ya' : 'Tidak');
        if (!empty($scheduleInfo)) {
            $sch = array_map(fn($j) => "{$j['hari']} {$j['jam_mulai']}-{$j['jam_selesai']} ({$j['mata_kuliah']})", $scheduleInfo);
            $lines[] = "Jadwal Kuliah Siakad Pemain: " . implode('; ', $sch);
        }
    }

    if (!empty($topSlots)) {
        $slotsTxt = array_map(fn($sl) => "{$sl['hari']} {$sl['slot']} (Bebas {$sl['free_pct']}%, Bentrok {$sl['conflict_count']} mhs)", $topSlots);
        $lines[] = "REKOMENDASI SLOT JADWAL SIAKAD TERBAIK: " . implode(' | ', $slotsTxt);
    }

    if (!empty($sopList)) {
        $lines[] = "ATURAN SOP UKM:";
        foreach ($sopList as $sp) {
            $lines[] = "* {$sp['pasal']} ({$sp['topik']}): " . mb_substr((string)$sp['isi_sop'], 0, 260);
        }
    }

    $lines[] = "CATATAN DATA: Database saat ini menyimpan data roster, jadwal kuliah Siakad, sesi latihan, presensi GPS Haversine, dan SOP UKM. Tidak ada kolom gol/assist pertandingan; jangan mengarang statistik pertandingan yang tidak tercantum.";

    $facts['context_text'] = implode("\n", $lines);
    return $facts;
}

/**
 * Fallback faktual berbasis database saat Gemini API belum aktif / offline.
 */
function build_factual_fallback(string $feature, array $facts, array $input): string
{
    $a = $facts['target_athlete'];
    $s = $facts['selected_sesi'];

    switch ($feature) {
        case 'player_analysis':
            if (!$a) {
                return "Data pemain tidak ditemukan pada database.";
            }
            $st = $a['eligible'] ? 'ELIGIBLE TURNAMEN (>=80% & Alpha <=2)' : 'PERLU EVALUASI';
            $gps = $a['avg_gps'] !== null ? $a['avg_gps'] . ' meter' : 'Belum ada data GPS';
            return "Analisis Pemain (Data Database Faktual — Mode Fallback)\n\n"
                . "Nama: {$a['nama_lengkap']} (NIM {$a['nim']})\n"
                . "Posisi & Prodi: {$a['posisi']} • {$a['prodi']} (Semester {$a['semester']})\n"
                . "Statistik Kehadiran ({$facts['total_sesi']} Sesi): Hadir {$a['jml_hadir']}, Terlambat {$a['jml_telat']}, Izin Disetujui {$a['jml_izin']}, Alpha {$a['jml_alpha']}\n"
                . "Skor Kelayakan SOP: {$a['pct']}% -> {$st}\n"
                . "Rata-rata Akurasi GPS Check-in: {$gps}\n\n"
                . "Rekomendasi Berbasis Data:\n"
                . ($a['eligible']
                    ? "- Disiplin kehadiran sudah memenuhi syarat turnamen (>=80%). Fokuskan latihan posisi {$a['posisi']} pada transisi cepat dan komunikasi lapangan.\n"
                    : "- Perlu meningkatkan kehadiran agar mencapai minimal 80% dan menjaga Alpha <=2 sesuai SOP Pasal 4.\n")
                . "- Catatan: Metrik gol/assist tidak tersedia di tabel database saat ini.\n"
                . "(Aktifkan GEMINI_API_KEY di .env untuk analisis taktis AI mendalam.)";

        case 'team_analysis':
            $posTxt = [];
            foreach ($facts['team_positions'] as $p => $c) {
                $posTxt[] = "{$p}: {$c} pemain";
            }
            $elig = $facts['is_staff']
                ? "{$facts['eligible_count']} dari " . count($facts['athletes']) . " atlet berstatus ELIGIBLE turnamen (>=80%, Alpha <=2)."
                : "Total {$facts['team_total']} atlet terdaftar pada roster aktif.";
            return "Analisis Keseimbangan Tim UKM Futsal STMM (Mode Fallback Database)\n\n"
                . "• Total Roster: {$facts['team_total']} atlet aktif.\n"
                . "• Distribusi Posisi: " . implode(', ', $posTxt) . ".\n"
                . "• Kesiapan Disiplin: {$elig}\n"
                . "• Rekomendasi Formasi Dasar: Dengan komposisi saat ini, formasi 1-2-1 (Diamond) atau 2-2 dapat dirotasi optimal dengan Anchor mengontrol tempo dan Flank melakukan overlapping.\n"
                . "(Tambahkan GEMINI_API_KEY valid di .env untuk evaluasi koordinasi tim berbasis Gemini AI.)";

        case 'match_assistant':
            $sesiInfo = $s ? "{$s['kode_sesi']} ({$s['judul_sesi']}) di {$s['nama_lapangan']}" : 'Belum ada sesi terpilih';
            $hadirCnt = $s ? (int)$s['jml_hadir'] : 0;
            return "Asisten Pertandingan & Kesiapan Sesi (Mode Fallback Database)\n\n"
                . "• Sesi Terkait: {$sesiInfo}\n"
                . "• Partisipasi Tercatat: {$hadirCnt} atlet hadir/terlambat.\n"
                . "• Strategi Pra-Pertandingan: Maksimalkan pemanasan 15 menit, kunci pressing di area tengah, dan prioritaskan pemain berstatus Eligible (>=80%) sebagai starting four.\n\n"
                . "Catatan Estimasi AI: Prediksi & estimasi kesiapan ini bersifat pendukung keputusan berbasis data kehadiran database, bukan kepastian hasil pertandingan.";

        case 'training_assistant':
            $pos = trim((string)($input['target_posisi'] ?? ($a['posisi'] ?? 'Semua Posisi')));
            return "Program Latihan Futsal Terstruktur — Fokus {$pos} (Mode Fallback)\n\n"
                . "1. Pemanasan & Mobilitas (15 menit): Dynamic stretching + rondo 4v1 sentuhan cepat.\n"
                . "2. Teknik Spesifik {$pos} (30 menit): Kontrol telapak (sole control), passing satu-dua, dan finishing sudut sempit.\n"
                . "3. Stamina & Transisi (25 menit): Interval shuttle sprint 4x20m + transisi bertahan 3v2.\n"
                . "4. Small-Sided Game & Evaluasi (20 menit): Skema 1-2-1 dan eksekusi set-piece kick-in.\n"
                . "(Aktifkan GEMINI_API_KEY di .env untuk program latihan personal otomatis dari Gemini AI.)";

        case 'recommendation_engine':
            $topSlot = $facts['top_siakad_slots'][0] ?? null;
            $slotLine = $topSlot
                ? "{$topSlot['hari']} {$topSlot['slot']} WIB ({$topSlot['free_pct']}% anggota bebas kuliah)"
                : 'Belum ada data jadwal Siakad';
            return "Rekomendasi Operasional & Strategi UKM Futsal STMM (Mode Fallback)\n\n"
                . "• Slot Latihan Paling Optimal (Siakad): {$slotLine}.\n"
                . "• Kesiapan Seleksi Turnamen: Prioritaskan pemain dengan tingkat kehadiran >=80% dan Alpha <=2 sesuai SOP Pasal 4.\n"
                . "• Disiplin Check-in: Pastikan seluruh peserta check-in dalam radius <=100m sebelum batas toleransi 15 menit.";

        case 'content_generator':
            $ctype = (string)($input['content_type'] ?? 'Pengumuman Latihan');
            $sesiTitle = $s ? "{$s['kode_sesi']} - {$s['judul_sesi']} ({$s['tanggal']} " . substr((string)$s['jam_mulai'], 0, 5) . " WIB @ {$s['nama_lapangan']})" : 'Latihan Rutin UKM Futsal STMM';
            return "[{$ctype} — Draft Berbasis Database]\n\n"
                . "Halo Squad UKM Futsal MMTC! ⚽🔥\n"
                . "Agenda terdekat: {$sesiTitle}.\n"
                . "Jangan lupa bawa sepatu futsal non-marking & shin guard, serta lakukan /checkin GPS maksimal 15 menit setelah mulai (radius <=100m).\n"
                . "Jika berhalangan karena kuliah Siakad, ajukan /izin H-2 jam lengkap dengan bukti. Sampai jumpa di lapangan!";

        default:
            return "Halo {$facts['user_name']}! Saya FutsalMate AI. Saat ini database mencatat {$facts['team_total']} atlet aktif dan {$facts['total_sesi']} sesi latihan.\n"
                . "Untuk mengaktifkan jawaban generatif Gemini AI penuh, pasang GEMINI_API_KEY valid Anda pada file .env. Anda tetap dapat menanyakan aturan SOP UKM di Simulator RAG atau melihat statistik nyata di dashboard.";
    }
}

function run_futsal_ai_feature(PDO $pdo, array $user, string $feature, array $input = []): array
{
    $userId = (int)($user['id_user'] ?? 0);
    $facts = build_futsal_db_context($pdo, $user, $feature, $input);
    if (!empty($facts['forbidden'])) {
        return [
            'ok'    => false,
            'code'  => 'FORBIDDEN',
            'error' => $facts['error'],
        ];
    }

    $systemPrompt = "Kamu adalah AI Engineer & Taktik Futsal profesional untuk aplikasi FutsalMate STMM (UKM Futsal MMTC Yogyakarta).\n"
        . "Aturan wajib:\n"
        . "1. Jawab dalam Bahasa Indonesia yang terstruktur, jelas, dan aplikatif.\n"
        . "2. Gunakan HANYA data faktual di bagian FAKTA DATABASE. DILARANG mengarang angka gol, assist, skor pertandingan, atau statistik yang tidak ada.\n"
        . "3. Jika pengguna meminta prediksi pertandingan, sertakan kalimat keterangan bahwa hasil merupakan estimasi AI, bukan kepastian.\n\n"
        . "=== FAKTA DATABASE ===\n" . $facts['context_text'];

    $userPrompt = match ($feature) {
        'player_analysis' => "Lakukan AI Player Analysis mendalam untuk pemain target. Bahas kekuatan berbasis disiplin/posisi, area peningkatan, kesiapan SOP turnamen, dan rencana latihan spesifik posisinya.",
        'team_analysis' => "Lakukan AI Team Analysis menyeluruh untuk UKM Futsal STMM: evaluasi distribusi posisi, tingkat kelayakan turnamen, keseimbangan skuad, rekomendasi formasi & koordinasi.",
        'match_assistant' => "Berikan AI Match Assistant untuk sesi/pertandingan terpilih: analisis kesiapan skuad, estimasi performa berbasis data kehadiran (sertakan disclaimer bahwa prediksi adalah estimasi AI, bukan kepastian), strategi pra-pertandingan, dan poin evaluasi.",
        'training_assistant' => "Buatkan program latihan futsal detail (pemanasan, teknik posisi " . trim((string)($input['target_posisi'] ?? 'Semua Posisi')) . ", peningkatan stamina, drill tim, dan evaluasi perkembangan) fokus pada: " . trim((string)($input['goal'] ?? 'Peningkatan performa tim')),
        'recommendation_engine' => "Berikan rekomendasi konkret dari AI Recommendation Engine: kandidat starting roster, anggota yang perlu pembinaan kehadiran, rekomendasi jadwal latihan terbaik dari data Siakad, dan fokus strategi latihan berikutnya.",
        'content_generator' => "Buatkan konten siap publikasi bertipe '" . trim((string)($input['content_type'] ?? 'Pengumuman Kegiatan')) . "' dengan catatan tambahan: '" . trim((string)($input['brief'] ?? 'Ringkas, menarik, dan informatif untuk mahasiswa STMM')) . "' berdasarkan fakta sesi dan statistik terbaru.",
        default => trim((string)($input['prompt'] ?? 'Berikan ringkasan kondisi tim UKM Futsal STMM saat ini.')),
    };

    $contents = [];
    if (!empty($input['history']) && is_array($input['history'])) {
        foreach (array_slice($input['history'], -10) as $msg) {
            $role = ($msg['role'] ?? '') === 'model' ? 'model' : 'user';
            $txt = trim((string)($msg['content'] ?? ''));
            if ($txt !== '') {
                $contents[] = ['role' => $role, 'parts' => [['text' => $txt]]];
            }
        }
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => $userPrompt]]];

    $aiRes = gemini_call_api($pdo, $userId, $feature, $contents, $systemPrompt, [
        'temperature' => $feature === 'content_generator' ? 0.6 : 0.25,
        'max_tokens'  => 950,
    ]);

    if ($aiRes['ok']) {
        $text = $aiRes['text'];
        if ($feature === 'match_assistant' && !str_contains(strtolower($text), 'estimasi ai')) {
            $text .= "\n\nCatatan: Prediksi dan estimasi ini dihasilkan oleh AI berdasarkan data database yang tersedia, bukan kepastian hasil.";
        }
        return [
            'ok'        => true,
            'mode'      => 'gemini_live',
            'model'     => $aiRes['model'],
            'ms'        => $aiRes['ms'],
            'tokens'    => $aiRes['total_tok'],
            'text'      => $text,
            'facts'     => $facts,
        ];
    }

    $fallbackText = build_factual_fallback($feature, $facts, $input);
    gemini_log_usage($pdo, $userId, $feature, gemini_select_model($feature), 'fallback', 0, (int)($aiRes['ms'] ?? 10), 0, 0, 0, $aiRes['error'] ?? 'Fallback mode');

    return [
        'ok'         => true,
        'mode'       => 'fallback',
        'model'      => gemini_select_model($feature),
        'ms'         => (int)($aiRes['ms'] ?? 10),
        'tokens'     => 0,
        'warn'       => $aiRes['error'] ?? 'Menggunakan ringkasan faktual database.',
        'warn_code'  => $aiRes['code'] ?? 'FALLBACK',
        'text'       => $fallbackText,
        'facts'      => $facts,
    ];
}

function get_ai_monitoring_stats(PDO $pdo): array
{
    $totalReq = (int)$pdo->query("SELECT COUNT(*) FROM ai_usage_logs")->fetchColumn();
    $successReq = (int)$pdo->query("SELECT COUNT(*) FROM ai_usage_logs WHERE status = 'success'")->fetchColumn();
    $errorReq = (int)$pdo->query("SELECT COUNT(*) FROM ai_usage_logs WHERE status IN ('error','rate_limited')")->fetchColumn();
    $fallbackReq = (int)$pdo->query("SELECT COUNT(*) FROM ai_usage_logs WHERE status IN ('fallback','unconfigured')")->fetchColumn();
    $avgMs = (int)$pdo->query("SELECT COALESCE(ROUND(AVG(response_time_ms)), 0) FROM ai_usage_logs")->fetchColumn();
    $tokensToday = (int)$pdo->query("SELECT COALESCE(SUM(total_tokens), 0) FROM ai_usage_logs WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $tokensAll = (int)$pdo->query("SELECT COALESCE(SUM(total_tokens), 0) FROM ai_usage_logs")->fetchColumn();

    $perFeatureRows = $pdo->query(
        "SELECT feature,
                COUNT(*) AS total,
                SUM(status = 'success') AS ok_cnt,
                SUM(status IN ('error','rate_limited')) AS err_cnt,
                COALESCE(ROUND(AVG(response_time_ms)), 0) AS avg_ms,
                COALESCE(SUM(total_tokens), 0) AS tokens
         FROM ai_usage_logs
         GROUP BY feature"
    )->fetchAll();

    $perFeature = [];
    foreach ($perFeatureRows as $r) {
        $perFeature[$r['feature']] = $r;
    }

    $recentLogs = $pdo->query(
        "SELECT l.id_log, l.feature, l.model, l.status, l.http_code, l.response_time_ms, l.total_tokens, l.error_message, l.created_at,
                u.nama_tampilan
         FROM ai_usage_logs l
         LEFT JOIN users u ON u.id_user = l.id_user
         ORDER BY l.id_log DESC
         LIMIT 25"
    )->fetchAll();

    return [
        'configured'   => gemini_is_configured(),
        'model'        => gemini_select_model('assistant'),
        'rate_limit'   => defined('GEMINI_RATE_LIMIT_PER_MIN') ? (int)GEMINI_RATE_LIMIT_PER_MIN : 20,
        'daily_budget' => defined('GEMINI_DAILY_TOKEN_BUDGET') ? (int)GEMINI_DAILY_TOKEN_BUDGET : 100000,
        'total_req'    => $totalReq,
        'success_req'  => $successReq,
        'error_req'    => $errorReq,
        'fallback_req' => $fallbackReq,
        'avg_ms'       => $avgMs,
        'tokens_today' => $tokensToday,
        'tokens_all'   => $tokensAll,
        'per_feature'  => $perFeature,
        'recent_logs'  => $recentLogs,
    ];
}
