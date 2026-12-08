<?php
declare(strict_types=1);

/**
 * Algoritma analisis irisan jadwal kuliah Siakad untuk rekomendasi waktu latihan optimal
 * serta pembuatan matriks heatmap Senin - Sabtu (16:00 - 22:00).
 */
function compute_schedule_matrix(
    PDO $pdo,
    int $startHour = 16,
    int $endHour = 22,
    float $durationHours = 2.5,
    int $minPresencePct = 80,
    int $breakMinutes = 30
): array {
    $athletes = $pdo->query(
        "SELECT telegram_user_id, nama_lengkap, nim, prodi, semester, posisi, is_kapten
         FROM anggota
         WHERE role != 'Pelatih'
         ORDER BY nama_lengkap ASC"
    )->fetchAll();

    $totalAthletes = count($athletes);
    $athleteMap = [];
    foreach ($athletes as $ath) {
        $athleteMap[(int)$ath['telegram_user_id']] = $ath;
    }

    $schedules = $pdo->query(
        "SELECT id_jadwal, telegram_user_id, hari, jam_mulai, jam_selesai, mata_kuliah, ruang
         FROM jadwal_kuliah"
    )->fetchAll();

    $days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $schedulesByDay = array_fill_keys($days, []);

    foreach ($schedules as $row) {
        $hari = $row['hari'];
        if (!isset($schedulesByDay[$hari])) {
            continue;
        }
        $startMin = time_to_minutes($row['jam_mulai']);
        $endMin   = time_to_minutes($row['jam_selesai']) + $breakMinutes; // tambah jeda istirahat pasca praktikum
        $schedulesByDay[$hari][] = [
            'telegram_user_id' => (int)$row['telegram_user_id'],
            'start_min'        => $startMin,
            'end_min'          => $endMin,
            'jam_mulai'        => substr($row['jam_mulai'], 0, 5),
            'jam_selesai'      => substr($row['jam_selesai'], 0, 5),
            'mata_kuliah'      => $row['mata_kuliah'],
            'ruang'            => $row['ruang'],
        ];
    }

    // 1. Bangun Heatmap Per Jam (16.00 - 22.00)
    $heatmap = [];
    for ($h = $startHour; $h < $endHour; $h++) {
        $slotStartMin = $h * 60;
        $slotEndMin   = ($h + 1) * 60;
        $slotLabel    = sprintf('%02d.00 – %02d.00', $h, $h + 1);
        $rowCells     = [];

        foreach ($days as $day) {
            $conflicts = [];
            $busyIds = [];

            foreach ($schedulesByDay[$day] as $cls) {
                if ($cls['start_min'] < $slotEndMin && $cls['end_min'] > $slotStartMin) {
                    $uid = $cls['telegram_user_id'];
                    if (!isset($busyIds[$uid]) && isset($athleteMap[$uid])) {
                        $busyIds[$uid] = true;
                        $ath = $athleteMap[$uid];
                        $conflicts[] = [
                            'telegram_user_id' => $uid,
                            'nama_lengkap'     => $ath['nama_lengkap'],
                            'nim'              => $ath['nim'],
                            'prodi'            => $ath['prodi'],
                            'semester'         => (int)$ath['semester'],
                            'posisi'           => $ath['posisi'],
                            'mata_kuliah'      => $cls['mata_kuliah'],
                            'ruang'            => $cls['ruang'],
                            'jam'              => $cls['jam_mulai'] . '–' . $cls['jam_selesai'],
                        ];
                    }
                }
            }

            $busyCount = count($busyIds);
            $freeCount = max(0, $totalAthletes - $busyCount);
            $pct = $totalAthletes > 0 ? round(($freeCount / $totalAthletes) * 100, 1) : 0.0;

            $rowCells[$day] = [
                'hari'       => $day,
                'slot_label' => $slotLabel,
                'free_count' => $freeCount,
                'busy_count' => $busyCount,
                'pct'        => $pct,
                'conflicts'  => $conflicts,
            ];
        }

        $heatmap[] = [
            'slot_label' => $slotLabel,
            'start_hour' => $h,
            'cells'      => $rowCells,
        ];
    }

    // 2. Evaluasi Kandidat Sesi Berdurasi $durationHours (step 30 menit)
    $durationMin = (int)round($durationHours * 60);
    $rangeStartMin = $startHour * 60;
    $rangeEndMin = $endHour * 60;

    $bestPerDay = [];
    foreach ($days as $day) {
        $bestDayCandidate = null;
        for ($candStart = $rangeStartMin; ($candStart + $durationMin) <= $rangeEndMin; $candStart += 30) {
            $candEnd = $candStart + $durationMin;
            $busyIds = [];
            $conflicts = [];

            foreach ($schedulesByDay[$day] as $cls) {
                if ($cls['start_min'] < $candEnd && $cls['end_min'] > $candStart) {
                    $uid = $cls['telegram_user_id'];
                    if (!isset($busyIds[$uid]) && isset($athleteMap[$uid])) {
                        $busyIds[$uid] = true;
                        $ath = $athleteMap[$uid];
                        $conflicts[] = [
                            'telegram_user_id' => $uid,
                            'nama_lengkap'     => $ath['nama_lengkap'],
                            'nim'              => $ath['nim'],
                            'prodi'            => $ath['prodi'],
                            'semester'         => (int)$ath['semester'],
                            'posisi'           => $ath['posisi'],
                            'mata_kuliah'      => $cls['mata_kuliah'],
                            'ruang'            => $cls['ruang'],
                            'jam'              => $cls['jam_mulai'] . '–' . $cls['jam_selesai'],
                        ];
                    }
                }
            }

            $busyCount = count($busyIds);
            $freeCount = max(0, $totalAthletes - $busyCount);
            $freePct = $totalAthletes > 0 ? round(($freeCount / $totalAthletes) * 100) : 0;

            // Bonus kecil untuk slot malam ideal (18:00-19:30 start) agar tie-breaker natural
            $eveningBonus = ($candStart >= 18 * 60 && $candStart <= 19 * 60) ? 0.25 : 0.0;
            $score = min(10.0, round(($freePct / 10.0) + $eveningBonus, 1));

            // Hitung pilar tim siap (Kiper & Anchor)
            $readyPillars = [];
            foreach ($athletes as $ath) {
                $uid = (int)$ath['telegram_user_id'];
                if (!isset($busyIds[$uid]) && in_array($ath['posisi'], ['Kiper', 'Anchor', 'Pivot'], true)) {
                    $readyPillars[] = $ath['nama_lengkap'] . ' (' . $ath['posisi'] . ')';
                }
            }

            $candidate = [
                'hari'          => $day,
                'jam_mulai'     => minutes_to_time($candStart),
                'jam_selesai'   => minutes_to_time($candEnd),
                'jam_mulai_disp'=> minutes_to_dot($candStart),
                'jam_selesai_disp'=> minutes_to_dot($candEnd),
                'durasi_jam'    => $durationHours,
                'total_atlet'   => $totalAthletes,
                'free_count'    => $freeCount,
                'busy_count'    => $busyCount,
                'free_pct'      => $freePct,
                'score'         => $score,
                'meets_min'     => $freePct >= $minPresencePct,
                'conflicts'     => $conflicts,
                'ready_pillars' => array_slice($readyPillars, 0, 3),
            ];

            if (
                $bestDayCandidate === null
                || $candidate['free_count'] > $bestDayCandidate['free_count']
                || ($candidate['free_count'] === $bestDayCandidate['free_count'] && $candidate['score'] > $bestDayCandidate['score'])
            ) {
                $bestDayCandidate = $candidate;
            }
        }

        if ($bestDayCandidate !== null) {
            $bestPerDay[] = $bestDayCandidate;
        }
    }

    usort($bestPerDay, function (array $a, array $b): int {
        if ($b['free_count'] !== $a['free_count']) {
            return $b['free_count'] <=> $a['free_count'];
        }
        return $b['score'] <=> $a['score'];
    });

    $topRecommendations = array_slice($bestPerDay, 0, 3);

    // Hitung breakdown prodi
    $prodiCounts = [];
    foreach ($athletes as $ath) {
        $p = $ath['prodi'];
        $prodiCounts[$p] = ($prodiCounts[$p] ?? 0) + 1;
    }

    return [
        'total_athletes'  => $totalAthletes,
        'prodi_counts'    => $prodiCounts,
        'heatmap'         => $heatmap,
        'recommendations' => $topRecommendations,
    ];
}

function time_to_minutes(string $timeStr): int
{
    $parts = explode(':', $timeStr);
    $h = (int)($parts[0] ?? 0);
    $m = (int)($parts[1] ?? 0);
    return ($h * 60) + $m;
}

function minutes_to_time(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d:%02d:00', $h, $m);
}

function minutes_to_dot(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d.%02d', $h, $m);
}
