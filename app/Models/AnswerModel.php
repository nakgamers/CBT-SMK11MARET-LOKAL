<?php

namespace App\Models;

use CodeIgniter\Model;

class AnswerModel extends Model
{
    protected $table         = 'answers';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['attempt_id', 'question_id', 'jawaban', 'jawaban_teks', 'nilai', 'dinilai', 'ragu', 'benar'];

    /** @return array<int, array> jawaban di-index question_id */
    public function petaAttempt(int $attemptId): array
    {
        $out = [];
        foreach ($this->where('attempt_id', $attemptId)->findAll() as $r) {
            $out[(int) $r['question_id']] = $r;
        }

        return $out;
    }

    /**
     * Rekap benar/salah per butir soal untuk satu ujian, dari flag `benar` yang
     * ditulis saat penilaian. Hanya attempt 'selesai' dihitung.
     *
     * Hanya soal PG yang dihitung — jawaban esai tidak punya flag benar/salah
     * (dinilai manual lewat kolom `nilai`), jadi difilter join questions.
     *
     * Catatan: soal yang tidak pernah disentuh siswa TIDAK punya baris di sini,
     * jadi jumlah "kosong" harus dihitung pemanggil dari daftar peserta yang
     * benar-benar menerima soal itu (urutan attempt), bukan dari tabel ini.
     *
     * @return array<int, array{benar:int,salah:int}>
     */
    public function rekapButir(int $examId): array
    {
        $rows = $this->select('answers.question_id,
                SUM(answers.benar = 1) AS benar,
                SUM(answers.benar = 0) AS salah')
            ->join('attempts', 'attempts.id = answers.attempt_id')
            ->join('questions', 'questions.id = answers.question_id')
            ->where('attempts.exam_id', $examId)
            ->where('attempts.status', 'selesai')
            ->where('questions.tipe', 'pg')
            ->groupBy('answers.question_id')
            ->findAll();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['question_id']] = [
                'benar' => (int) $r['benar'],
                'salah' => (int) $r['salah'],
            ];
        }

        return $out;
    }

    /**
     * Sebaran pilihan per soal (A-E), untuk melihat pengecoh mana yang menarik
     * jawaban. Hanya attempt selesai, dan hanya soal PG (esai tidak punya
     * pilihan A-E).
     *
     * @return array<int, array<string,int>> [question_id][A..E] => jumlah
     */
    public function sebaranPilihan(int $examId): array
    {
        $rows = $this->select('answers.question_id, answers.jawaban, COUNT(*) AS n')
            ->join('attempts', 'attempts.id = answers.attempt_id')
            ->join('questions', 'questions.id = answers.question_id')
            ->where('attempts.exam_id', $examId)
            ->where('attempts.status', 'selesai')
            ->where('questions.tipe', 'pg')
            ->where('answers.jawaban IS NOT NULL')
            ->groupBy('answers.question_id, answers.jawaban')
            ->findAll();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['question_id']][strtoupper((string) $r['jawaban'])] = (int) $r['n'];
        }

        return $out;
    }

    /** Hapus semua jawaban yang tersimpan untuk attempt. */
    public function hapusUntukAttempt(int $attemptId): void
    {
        $this->where('attempt_id', $attemptId)->delete();
    }

    /**
     * Simpan/ubah 1 jawaban (autosave).
     */
    public function simpan(int $attemptId, int $questionId, ?string $jawaban, ?bool $ragu = null): void
    {
        $row  = $this->where('attempt_id', $attemptId)->where('question_id', $questionId)->first();
        $data = ['jawaban' => $jawaban];
        if ($ragu !== null) {
            $data['ragu'] = $ragu ? 1 : 0;
        }

        if ($row) {
            $this->update($row['id'], $data);

            return;
        }

        $this->insert($data + ['attempt_id' => $attemptId, 'question_id' => $questionId]);
    }

    /**
     * Simpan/ubah 1 jawaban esai (autosave teks bebas).
     * Kolom `jawaban` (CHAR(1)) dibiarkan NULL — esai tidak punya pilihan
     * A-E — dan flag `benar` direset ke NULL karena esai tidak dinilai
     * otomatis. Nilai lama (bila ada) ikut direset: jawaban yang diubah
     * setelah dinilai harus dinilai ulang.
     */
    public function simpanTeks(int $attemptId, int $questionId, ?string $teks, ?bool $ragu = null): void
    {
        $row  = $this->where('attempt_id', $attemptId)->where('question_id', $questionId)->first();
        $data = [
            'jawaban'      => null,
            'jawaban_teks' => $teks,
            'benar'        => null,
        ];
        if ($ragu !== null) {
            $data['ragu'] = $ragu ? 1 : 0;
        }

        if ($row) {
            // Nilai lama hanya direset bila teksnya benar-benar berubah —
            // autosave yang tidak mengubah isi tidak boleh menghapus nilai.
            if ((string) ($row['jawaban_teks'] ?? '') !== (string) $teks) {
                $data['nilai']   = null;
                $data['dinilai'] = 0;
            }
            $this->update($row['id'], $data);

            return;
        }

        $this->insert($data + ['attempt_id' => $attemptId, 'question_id' => $questionId, 'nilai' => null, 'dinilai' => 0]);
    }
}
