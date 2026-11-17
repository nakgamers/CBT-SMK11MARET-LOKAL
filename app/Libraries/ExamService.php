<?php

namespace App\Libraries;

use App\Models\AttemptModel;
use App\Models\QuestionModel;

/**
 * Logika ujian yang dipakai bersama oleh jalur web (Exam) dan API v1.
 *
 * Satu-satunya sumber kebenaran untuk pembuatan attempt dan urutan soal —
 * jangan duplikasi logika ini di controller lain.
 */
class ExamService
{
    /**
     * Buat attempt baru untuk siswa pada ujian ini.
     * deadline = paling cepat antara (mulai kerja + durasi) dan akhir jadwal.
     */
    public static function buatAttempt(array $exam, int $studentId, ?string $ip = null): array
    {
        $ids = model(QuestionModel::class)->idsUntukUjian(
            (int) $exam['bank_id'],
            (int) $exam['jumlah_soal'],
            (bool) $exam['acak_soal']
        );

        $deadline = min(time() + (int) $exam['durasi_menit'] * 60, strtotime((string) $exam['selesai_at']));

        $model = model(AttemptModel::class);
        $id    = $model->insert([
            'exam_id'     => (int) $exam['id'],
            'student_id'  => $studentId,
            'urutan'      => json_encode(array_values($ids)),
            'started_at'  => date('Y-m-d H:i:s'),
            'deadline_at' => date('Y-m-d H:i:s', $deadline),
            'status'      => 'berlangsung',
            'ip'          => $ip,
        ], true);

        return $model->find($id);
    }

    /**
     * Ambil soal sesuai urutan $ids. Bila $acakOpsi, urutan opsi diacak
     * deterministik per (attempt, soal) — tidak perlu disimpan, hasilnya
     * sama setiap kali halaman dibuka.
     *
     * Soal esai tidak punya opsi: 'urut_opsi' dikembalikan kosong.
     *
     * @param list<int> $ids
     */
    public static function soalTerurut(array $ids, bool $acakOpsi, int $attemptId): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = model(QuestionModel::class)->whereIn('id', $ids)->findAll();
        $map  = [];
        foreach ($rows as $r) {
            $map[(int) $r['id']] = $r;
        }

        $out = [];
        foreach ($ids as $qid) {
            if (! isset($map[$qid])) {
                continue; // soal dihapus admin setelah ujian dimulai
            }
            $q    = $map[$qid];
            $urut = [];
            if (($q['tipe'] ?? 'pg') === 'pg') {
                foreach (['A', 'B', 'C', 'D', 'E'] as $k) {
                    if (($q['opsi_' . strtolower($k)] ?? '') !== '' && $q['opsi_' . strtolower($k)] !== null) {
                        $urut[] = $k;
                    }
                }

                if ($acakOpsi && count($urut) > 1) {
                    mt_srand($attemptId * 100000 + $qid);
                    shuffle($urut);
                    mt_srand();
                }
            }

            $q['urut_opsi'] = $urut;
            $out[]          = $q;
        }

        return $out;
    }
}
