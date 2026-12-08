<?php
declare(strict_types=1);

/**
 * Engine tanya jawab SOP berbasis dokumen knowledge_base/ & tabel knowledge_sop (RAG / Keyword Scoring).
 */

function sync_knowledge_base_folder(PDO $pdo): int
{
    if (!is_dir(KB_DIR)) {
        return 0;
    }

    $files = glob(KB_DIR . DIRECTORY_SEPARATOR . '*.{md,txt}', GLOB_BRACE) ?: [];
    $synced = 0;

    $checkStmt = $pdo->prepare('SELECT id_dokumen FROM knowledge_sop WHERE file_sumber = :file LIMIT 1');
    $insertStmt = $pdo->prepare(
        'INSERT INTO knowledge_sop (id_dokumen, topik, pasal, kata_kunci, isi_sop, file_sumber)
         VALUES (:id, :topik, :pasal, :kata_kunci, :isi, :file)'
    );

    foreach ($files as $filePath) {
        $basename = basename($filePath);
        $checkStmt->execute(['file' => $basename]);
        if ($checkStmt->fetch()) {
            continue;
        }

        $raw = file_get_contents($filePath);
        if ($raw === false || trim($raw) === '') {
            continue;
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($raw)) ?: [];
        $topik = trim(ltrim($lines[0] ?? $basename, '# '));
        $pasal = 'Dokumen SOP';
        foreach ($lines as $line) {
            if (preg_match('/(Pasal\s+\d+(?:\s*[-–]\s*\d+)?)/i', $line, $m)) {
                $pasal = $m[1];
                break;
            }
        }

        // Ambil kata kunci frekuensi tinggi
        $clean = strtolower(preg_replace('/[^a-z0-9\s]/i', ' ', $raw));
        $words = array_filter(explode(' ', $clean), fn($w) => strlen($w) >= 4);
        $freq = array_count_values($words);
        arsort($freq);
        $keywords = implode(', ', array_slice(array_keys($freq), 0, 12));

        $insertStmt->execute([
            'id'         => generate_id('SOP'),
            'topik'      => mb_substr($topik, 0, 140),
            'pasal'      => $pasal,
            'kata_kunci' => mb_substr($keywords, 0, 250),
            'isi'        => trim($raw),
            'file'       => $basename,
        ]);
        $synced++;
    }

    return $synced;
}

function query_sop_rag(PDO $pdo, string $question): array
{
    $start = microtime(true);
    $qClean = strtolower(trim(preg_replace('/[^a-z0-9\s%]/i', ' ', $question)));
    $qTokens = array_values(array_unique(array_filter(
        preg_split('/\s+/', $qClean) ?: [],
        fn($w) => strlen($w) >= 2 && !in_array($w, ['yang', 'buat', 'untuk', 'dengan', 'atau', 'dari', 'apakah', 'berapa', 'bagaimana', 'kapan', 'kalau', 'jika', 'bisa', 'tidak'], true)
    )));

    $docs = $pdo->query('SELECT * FROM knowledge_sop ORDER BY updated_at DESC')->fetchAll();

    // Sinonim kasual mahasiswa -> istilah SOP resmi
    $synonyms = [
        'telat'     => ['terlambat', 'menit', 'batas', 'toleransi'],
        'absen'     => ['presensi', 'kehadiran', 'checkin', 'checkout'],
        'turnamen'  => ['seleksi', 'piala', 'liga', 'eligible', '80%'],
        'ikut'      => ['minimal', 'syarat', 'persentase', 'eligible'],
        'izin'      => ['dispensasi', 'bentrok', 'kuliah', 'sakit', 'surat'],
        'lokasi'    => ['gps', 'haversine', 'radius', '100m', 'gor'],
        'sepatu'    => ['non-marking', 'perlengkapan', 'etika'],
        'jadwal'    => ['siakad', 'kuliah', 'csv', 'susunjadwal'],
    ];

    $expandedTokens = $qTokens;
    foreach ($qTokens as $tok) {
        if (isset($synonyms[$tok])) {
            foreach ($synonyms[$tok] as $syn) {
                $expandedTokens[] = $syn;
            }
        }
    }
    $expandedTokens = array_values(array_unique($expandedTokens));

    $bestDoc = null;
    $bestScore = 0.0;
    $bestExcerpt = '';

    foreach ($docs as $doc) {
        $corpus = strtolower($doc['topik'] . ' ' . $doc['pasal'] . ' ' . $doc['kata_kunci'] . ' ' . $doc['isi_sop']);

        // Juga cek isi lengkap file di knowledge_base/ jika ada
        if (!empty($doc['file_sumber'])) {
            $kbFile = KB_DIR . DIRECTORY_SEPARATOR . basename($doc['file_sumber']);
            if (is_file($kbFile)) {
                $fileContent = file_get_contents($kbFile);
                if ($fileContent !== false) {
                    $corpus .= ' ' . strtolower($fileContent);
                }
            }
        }

        if (count($expandedTokens) === 0) {
            continue;
        }

        $hits = 0.0;
        foreach ($expandedTokens as $tok) {
            if (str_contains(strtolower($doc['topik'] . ' ' . $doc['kata_kunci']), $tok)) {
                $hits += 1.5;
            } elseif (str_contains($corpus, $tok)) {
                $hits += 1.0;
            }
        }

        $rawScore = $hits / max(count($qTokens) * 1.4, 1.0);
        $normScore = min(0.98, max(0.35, round($rawScore, 2)));

        if ($hits > 0 && $normScore > $bestScore) {
            $bestScore = $normScore;
            $bestDoc = $doc;

            // Cari paragraf paling relevan dari isi_sop / file
            $fullText = $doc['isi_sop'];
            if (!empty($doc['file_sumber']) && is_file(KB_DIR . DIRECTORY_SEPARATOR . basename($doc['file_sumber']))) {
                $rawMd = file_get_contents(KB_DIR . DIRECTORY_SEPARATOR . basename($doc['file_sumber']));
                if ($rawMd !== false) {
                    $fullText = $rawMd;
                }
            }
            $paragraphs = preg_split('/\n\s*\n/', trim($fullText)) ?: [$doc['isi_sop']];
            $bestPara = $doc['isi_sop'];
            $bestParaHits = -1;
            foreach ($paragraphs as $para) {
                $pLow = strtolower($para);
                if (str_starts_with(trim($para), '# ') || strlen(trim($para)) < 30) {
                    continue;
                }
                $pHits = 0;
                foreach ($expandedTokens as $tok) {
                    if (str_contains($pLow, $tok)) {
                        $pHits++;
                    }
                }
                if ($pHits > $bestParaHits) {
                    $bestParaHits = $pHits;
                    $bestPara = trim(strip_tags(str_replace(['**', '`', '#'], '', $para)));
                }
            }
            $bestExcerpt = $bestPara;
        }
    }

    $elapsedMs = max(12, (int)round((microtime(true) - $start) * 1000));

    if ($bestDoc === null) {
        return [
            'found'      => false,
            'score'      => 0.0,
            'topik'      => 'Belum Ditemukan di SOP',
            'pasal'      => '-',
            'quote'      => 'Maaf nih, aturan spesifik untuk pertanyaan itu belum tercantum di dokumen SOP UKM Futsal STMM yang tersimpan. Coba tanyakan dengan kata kunci seperti "turnamen", "80%", "GPS 100m", "terlambat", atau "izin kuliah".',
            'note'       => 'Kamu juga bisa menghubungi Pengurus Harian (@yusuf_anrula) atau mengunggah dokumen SOP baru di panel Repositori.',
            'file_sumber'=> 'knowledge_base/',
            'elapsed_ms' => $elapsedMs,
        ];
    }

    return [
        'found'      => true,
        'score'      => $bestScore,
        'topik'      => $bestDoc['topik'],
        'pasal'      => $bestDoc['pasal'] ?: 'Aturan UKM',
        'quote'      => $bestExcerpt ?: $bestDoc['isi_sop'],
        'note'       => 'Jawaban dirangkum otomatis dari basis pengetahuan resmi UKM Futsal MMTC Yogyakarta.',
        'file_sumber'=> $bestDoc['file_sumber'] ?: 'Database knowledge_sop',
        'elapsed_ms' => $elapsedMs,
    ];
}
