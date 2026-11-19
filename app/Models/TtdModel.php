<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Metadata tanda tangan digital. File PNG ada di disk (TtdStore),
 * DB hanya menampung metadata + path — seperti SelfieModel.
 */
class TtdModel extends Model
{
    protected $table         = 'tanda_tangan';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'exam_id', 'student_id', 'file_path',
        'file_size', 'width', 'height', 'hash', 'ip',
    ];

    /** TTD milik siswa pada satu ujian (null bila belum tanda tangan). */
    public function untukSiswa(int $examId, int $studentId): ?array
    {
        return $this->where('exam_id', $examId)
            ->where('student_id', $studentId)
            ->first();
    }

    /**
     * Daftar hadir: SEMUA siswa aktif peserta ujian, diurutkan nama.
     * Yang belum tanda tangan tetap masuk — kolom TTD-nya (file_path) NULL.
     *
     * @param int    $examId
     * @param string $kelas  '' = semua kelas peserta ujian; bila diisi, hanya kelas itu
     * @return list<array{id:int,nis:string,nama:string,kelas:string,file_path:?string,ttd_at:?string}>
     */
    public function daftarHadir(int $examId, string $kelas = ''): array
    {
        $exam = model(ExamModel::class)->find($examId);
        if (! $exam) {
            return [];
        }

        $q = $this->db->table('students s')
            ->select('s.id, s.nis, s.nama, s.kelas, t.id AS ttd_id, t.file_path, t.created_at AS ttd_at')
            ->join('tanda_tangan t', 't.student_id = s.id AND t.exam_id = ' . (int) $examId, 'left')
            ->where('s.aktif', 1);

        if (trim($kelas) !== '') {
            $q->where('s.kelas', trim($kelas));
        }

        $rows = $q->orderBy('s.nama', 'ASC')->get()->getResultArray();

        // hanya peserta ujian ini (kelas cocok dengan daftar kelas ujian)
        return array_values(array_filter($rows, static fn ($r) => ExamModel::untukKelas($exam, (string) $r['kelas'])));
    }

    /** Daftar kelas peserta ujian (untuk dropdown filter daftar hadir). */
    public function daftarKelas(int $examId): array
    {
        $rows = $this->daftarHadir($examId);

        $kelas = array_values(array_unique(array_map(
            static fn ($r) => (string) $r['kelas'],
            $rows
        )));
        natcasesort($kelas);

        return array_values($kelas);
    }
}
