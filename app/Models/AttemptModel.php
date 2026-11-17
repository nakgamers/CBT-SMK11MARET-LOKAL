<?php

namespace App\Models;

use CodeIgniter\Model;

class AttemptModel extends Model
{
    protected $table         = 'attempts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'exam_id', 'student_id', 'urutan', 'started_at', 'deadline_at',
        'submitted_at', 'status', 'skor', 'perlu_penilaian', 'benar', 'salah', 'kosong', 'ip',
        'pelanggaran_cheat', 'pelanggaran_terakhir_at',
        'gangguan_koneksi', 'gangguan_koneksi_terakhir_at',
    ];

    public function findAktif(int $examId, int $studentId): ?array
    {
        return $this->where('exam_id', $examId)->where('student_id', $studentId)->first();
    }

    /** Hasil per ujian untuk tabel nilai admin. */
    public function hasilUjian(int $examId): array
    {
        return $this->select('attempts.*, students.nis, students.nama, students.kelas')
            ->join('students', 'students.id = attempts.student_id', 'left')
            ->where('attempts.exam_id', $examId)
            ->orderBy('students.kelas')
            ->orderBy('students.nama')
            ->findAll();
    }

    /** @return array<int, array> attempt milik siswa, di-index exam_id */
    public function petaSiswa(int $studentId): array
    {
        $rows = $this->where('student_id', $studentId)->findAll();
        $out  = [];
        foreach ($rows as $r) {
            $out[(int) $r['exam_id']] = $r;
        }

        return $out;
    }

    /** @return list<int> */
    public function urutanIds(array $attempt): array
    {
        return array_map('intval', json_decode((string) $attempt['urutan'], true) ?: []);
    }

    /**
     * Catat siswa meninggalkan halaman ujian dan kosongkan jawaban
     * pilihan ganda attempt ini. Jawaban esai DIPERTAHANKAN — teks panjang
     * yang sudah diketik siswa tidak boleh hilang karena pelanggaran
     * (destruktif dan tidak bisa dipulihkan).
     * Pada pelanggaran ketiga attempt langsung difinalisasi.
     *
     * @return array{attempt: array, pelanggaran: int, dihentikan: bool}|null
     */
    public function catatPelanggaran(int $attemptId): ?array
    {
        $this->db->transStart();

        // Kunci baris attempt agar dua visibility event bersamaan tidak kehilangan hitungan.
        $attempt = $this->db->query(
            'SELECT * FROM attempts WHERE id = ? FOR UPDATE',
            [$attemptId]
        )->getRowArray();
        if (! $attempt || $attempt['status'] !== 'berlangsung') {
            $this->db->transComplete();

            return null;
        }

        $pelanggaran = min(3, (int) ($attempt['pelanggaran_cheat'] ?? 0) + 1);
        // Hapus HANYA jawaban PG (join questions, filter tipe='pg').
        // Jawaban esai (jawaban_teks) dipertahankan apa adanya.
        $this->db->query(
            'DELETE a FROM answers a JOIN questions q ON q.id = a.question_id
             WHERE a.attempt_id = ? AND q.tipe = ?',
            [$attemptId, 'pg']
        );
        $this->update($attemptId, [
            'pelanggaran_cheat'       => $pelanggaran,
            'pelanggaran_terakhir_at' => date('Y-m-d H:i:s'),
        ]);

        $dihentikan = $pelanggaran >= 3;
        if ($dihentikan) {
            $this->finalisasi($attemptId);
        }

        $this->db->transComplete();

        return [
            'attempt'     => $this->find($attemptId),
            'pelanggaran' => $pelanggaran,
            'dihentikan'  => $dihentikan,
        ];
    }

    /**
     * Catat gangguan koneksi tanpa menghapus jawaban atau menghentikan attempt.
     *
     * @return array{attempt: array, gangguan: int, dihentikan: bool}|null
     */
    public function catatGangguanKoneksi(int $attemptId): ?array
    {
        $this->db->transStart();
        $attempt = $this->db->query(
            'SELECT * FROM attempts WHERE id = ? FOR UPDATE',
            [$attemptId]
        )->getRowArray();
        if (! $attempt || $attempt['status'] !== 'berlangsung') {
            $this->db->transComplete();

            return null;
        }

        $gangguan = min(5, (int) ($attempt['gangguan_koneksi'] ?? 0) + 1);
        $this->update($attemptId, [
            'gangguan_koneksi'            => $gangguan,
            'gangguan_koneksi_terakhir_at' => date('Y-m-d H:i:s'),
        ]);

        // Gangguan koneksi hanya telemetry; tidak pernah memfinalisasi attempt.
        $dihentikan = false;

        $this->db->transComplete();

        return [
            'attempt'  => $this->find($attemptId),
            'gangguan' => $gangguan,
            'dihentikan' => $dihentikan,
        ];
    }

    /**
     * Nilai attempt & tandai selesai. Satu-satunya tempat skor dihitung —
     * dipakai submit manual maupun auto-submit saat waktu habis.
     * Idempoten: attempt yang sudah 'selesai' langsung dikembalikan apa adanya.
     *
     * Soal PG dinilai seperti sebelumnya (benar bila jawaban == kunci).
     * Soal esai TIDAK auto-dinilai: attempt ditandai perlu_penilaian=1 dan
     * skor dibiarkan NULL sampai semua esai dinilai guru lewat
     * hitungUlangSkor(). Benar/salah/kosong hanya menghitung soal PG.
     */
    public function finalisasi(int $attemptId): array
    {
        $attempt = $this->find($attemptId);
        if (! $attempt) {
            throw new \RuntimeException('Attempt tidak ditemukan: ' . $attemptId);
        }
        if ($attempt['status'] === 'selesai') {
            return $attempt;
        }

        $ids = $this->urutanIds($attempt);
        if ($ids === []) {
            $ids = [0]; // hindari pembagian nol pada ujian tanpa soal
        }

        $tipe  = [];
        $kunci = [];
        $bobot = [];
        foreach (model(QuestionModel::class)->whereIn('id', $ids)->findAll() as $q) {
            $tipe[(int) $q['id']]  = (string) ($q['tipe'] ?? 'pg');
            $kunci[(int) $q['id']] = strtoupper((string) ($q['kunci'] ?? ''));
            $bobot[(int) $q['id']] = max(1, (int) $q['bobot']);
        }

        $jawab       = model(AnswerModel::class)->petaAttempt($attemptId);
        $answerModel = model(AnswerModel::class);

        $benar = $salah = $kosong = 0;
        $poin  = 0;
        $total = 0;
        $adaEsai = false;

        foreach ($ids as $qid) {
            $total += $bobot[$qid] ?? 1;

            // Esai: tidak dihitung benar/salah/kosong, tidak auto-dinilai.
            if (($tipe[$qid] ?? 'pg') === 'esai') {
                $adaEsai = true;
                continue;
            }

            $isi = strtoupper((string) ($jawab[$qid]['jawaban'] ?? ''));

            if ($isi === '') {
                $kosong++;

                continue;
            }

            $cocok = isset($kunci[$qid]) && $kunci[$qid] !== '' && $isi === $kunci[$qid];
            if ($cocok) {
                $benar++;
                $poin += $bobot[$qid] ?? 1;
            } else {
                $salah++;
            }

            if (isset($jawab[$qid]['id'])) {
                $answerModel->update($jawab[$qid]['id'], ['benar' => $cocok ? 1 : 0]);
            }
        }

        // Tanpa esai: skor final seperti dulu. Dengan esai: skor ditunda
        // (NULL) sampai guru menilai semua esai — lihat hitungUlangSkor().
        $skor = $adaEsai ? null : ($total > 0 ? round($poin / $total * 100, 2) : 0.0);

        $this->update($attemptId, [
            'status'          => 'selesai',
            'submitted_at'    => date('Y-m-d H:i:s'),
            'benar'           => $benar,
            'salah'           => $salah,
            'kosong'          => $kosong,
            'skor'            => $skor,
            'perlu_penilaian' => $adaEsai ? 1 : 0,
        ]);

        return $this->find($attemptId);
    }

    /**
     * Hitung ulang skor setelah guru menilai jawaban esai.
     * Rumus: skor = (poin PG + poin esai) / total bobot semua soal × 100.
     *
     * Hanya menghitung bila attempt sudah 'selesai'. Bila masih ada esai
     * yang belum dinilai, skor tetap NULL dan perlu_penilaian tetap 1.
     */
    public function hitungUlangSkor(int $attemptId): array
    {
        $attempt = $this->find($attemptId);
        if (! $attempt) {
            throw new \RuntimeException('Attempt tidak ditemukan: ' . $attemptId);
        }
        if ($attempt['status'] !== 'selesai') {
            return $attempt;
        }

        $ids = $this->urutanIds($attempt);
        if ($ids === []) {
            return $attempt;
        }

        $tipe  = [];
        $bobot = [];
        foreach (model(QuestionModel::class)->whereIn('id', $ids)->findAll() as $q) {
            $tipe[(int) $q['id']]  = (string) ($q['tipe'] ?? 'pg');
            $bobot[(int) $q['id']] = max(1, (int) $q['bobot']);
        }

        $jawab  = model(AnswerModel::class)->petaAttempt($attemptId);
        $total  = 0;
        $poinPg = 0;
        $poinEsai = 0.0;
        $belumDinilai = false;

        foreach ($ids as $qid) {
            $b = $bobot[$qid] ?? 1;
            $total += $b;

            if (($tipe[$qid] ?? 'pg') === 'esai') {
                $a = $jawab[$qid] ?? null;
                if ($a === null || (int) ($a['dinilai'] ?? 0) !== 1) {
                    $belumDinilai = true;
                    continue;
                }
                // Nilai esai dijepit 0..bobot — jangan sampai melebihi bobot soal.
                $poinEsai += min($b, max(0, (float) ($a['nilai'] ?? 0)));
                continue;
            }

            if (! empty($jawab[$qid]['benar'])) {
                $poinPg += $b;
            }
        }

        if ($belumDinilai) {
            $this->update($attemptId, ['skor' => null, 'perlu_penilaian' => 1]);

            return $this->find($attemptId);
        }

        $skor = $total > 0 ? round(($poinPg + $poinEsai) / $total * 100, 2) : 0.0;
        $this->update($attemptId, ['skor' => $skor, 'perlu_penilaian' => 0]);

        return $this->find($attemptId);
    }

    public function finalisasiKedaluwarsa(int $examId): int
    {
        $now  = date('Y-m-d H:i:s');
        $rows = $this->where('exam_id', $examId)
            ->where('status', 'berlangsung')
            ->where('deadline_at <=', $now)
            ->findAll();

        $n = 0;
        foreach ($rows as $r) {
            $id = is_array($r) ? ($r['id'] ?? null) : ($r->id ?? null);
            if ($id) {
                $this->finalisasi((int) $id);
                $n++;
            }
        }

        return $n;
    }
}
