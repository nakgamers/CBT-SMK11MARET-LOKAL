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

    /**
     * Galeri admin tanda tangan, mengikuti pola SelfieModel::galeri.
     * Filter: ujian, kelas, ruang (kolom exams.ruang), tanggal TTD, cari nama/NIS.
     */
    public function galeri(array $f = [], int $limit = 48, int $offset = 0): array
    {
        $q = $this->db->table('tanda_tangan t')
            ->select('t.id, t.file_path, t.file_size, t.created_at,
                      stu.nis, stu.nama, stu.kelas, e.nama AS ujian, e.ruang')
            ->join('students stu', 'stu.id = t.student_id')
            ->join('exams e', 'e.id = t.exam_id');

        if (! empty($f['exam_id'])) {
            $q->where('t.exam_id', (int) $f['exam_id']);
        }
        if (! empty($f['kelas'])) {
            $q->where('stu.kelas', $f['kelas']);
        }
        if (! empty($f['ruang'])) {
            $q->where('e.ruang', $f['ruang']);
        }
        if (! empty($f['tanggal'])) {
            $q->where('DATE(t.created_at)', $f['tanggal']);
        }
        if (! empty($f['q'])) {
            $like = '%' . $f['q'] . '%';
            $q->groupStart()->like('stu.nama', $like, 'after')->orLike('stu.nis', $like, 'after')->groupEnd();
        }

        $total = (clone $q)->countAllResults(false);
        $rows  = $q->orderBy('t.created_at', 'DESC')->limit($limit, $offset)->get()->getResultArray();

        return [$rows, $total];
    }

    /** Daftar ruang ujian yang dipakai (untuk dropdown filter + ekspor per ruang). */
    public function daftarRuang(): array
    {
        $rows = $this->db->table('exams')
            ->select('ruang')->distinct()
            ->where('ruang IS NOT NULL')->where('ruang !=', '')
            ->orderBy('ruang')->get()->getResultArray();

        return array_column($rows, 'ruang');
    }

    /** Total ukuran file TTD di disk (byte) untuk info penyimpanan admin. */
    public function totalByte(): int
    {
        $row = $this->db->table('tanda_tangan')->selectSum('file_size', 'b')->get()->getRow();
        return (int) ($row->b ?? 0);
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
