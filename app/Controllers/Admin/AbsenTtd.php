<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\TtdStore;
use App\Models\ExamModel;
use App\Models\StudentModel;
use App\Models\TtdModel;

/**
 * Galeri absen tanda tangan untuk admin.
 *
 * Menggantikan galeri Absen Selfie (Admin\Selfie): menu yang sama
 * (admin/absen) kini menampilkan coretan TTD siswa, bukan foto selfie.
 * Alur selfie siswa (ujian dengan absen_selfie) TIDAK diubah — hanya
 * galeri adminnya yang diganti. File TTD ada di luar public/ dan
 * disajikan lewat controller ini dengan pemeriksaan sesi admin.
 */
class AbsenTtd extends BaseController
{
    public function index()
    {
        $f = [
            'exam_id' => (int) ($this->request->getGet('ujian') ?? 0),
            'kelas'   => trim((string) ($this->request->getGet('kelas') ?? '')),
            'ruang'   => trim((string) ($this->request->getGet('ruang') ?? '')),
            'tanggal' => trim((string) ($this->request->getGet('tanggal') ?? '')),
            'q'       => trim((string) ($this->request->getGet('q') ?? '')),
        ];
        if ($f['tanggal'] !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['tanggal'])) {
            $f['tanggal'] = '';
        }

        $page  = max(1, (int) ($this->request->getGet('hal') ?? 1));
        $per   = 48;
        $model = model(TtdModel::class);
        [$rows, $total] = $model->galeri($f, $per, ($page - 1) * $per);

        // Ruang ujian terpilih (untuk label tombol ekspor per ruang).
        $ruangTerpilih = '';
        if ($f['exam_id']) {
            $exam = model(ExamModel::class)->find($f['exam_id']);
            $ruangTerpilih = trim((string) ($exam['ruang'] ?? ''));
        }

        // Bila hanya ruang yang dipilih (belum ujian): tampilkan tombol
        // ekspor untuk tiap ujian di ruang itu — tetap 1 file per ruang.
        $ruangExams = [];
        if (! $f['exam_id'] && $f['ruang'] !== '') {
            $ruangExams = model(ExamModel::class)
                ->where('ruang', $f['ruang'])->orderBy('mulai_at', 'DESC')->findAll();
        }

        // Daftar semua ruang beserta ujiannya, supaya tombol ekspor per ruang
        // selalu terlihat — tidak perlu memilih filter dulu.
        $semuaRuang = [];
        if (! $f['exam_id'] && $f['ruang'] === '') {
            $semua = model(ExamModel::class)
                ->where('ruang IS NOT NULL')->where('ruang !=', '')
                ->orderBy('ruang')->orderBy('mulai_at', 'DESC')->findAll();
            foreach ($semua as $e) {
                $semuaRuang[trim((string) $e['ruang'])][] = $e;
            }
        }

        return view('admin/absen_ttd', [
            'title'        => 'Absen Tanda Tangan',
            'rows'         => $rows,
            'total'        => $total,
            'page'         => $page,
            'pages'        => (int) ceil($total / $per),
            'f'            => $f,
            'exams'        => model(ExamModel::class)->orderBy('mulai_at', 'DESC')->findAll(),
            'kelas'        => array_column(model(StudentModel::class)->distinct()->select('kelas')->orderBy('kelas')->findAll(), 'kelas'),
            'ruang'        => $model->daftarRuang(),
            'ruangTerpilih' => $ruangTerpilih,
            'ruangExams'   => $ruangExams,
            'semuaRuang'   => $semuaRuang,
            'totalKB'      => round($model->totalByte() / 1024),
        ]);
    }

    /** Sajikan gambar TTD untuk admin (satu-satunya jalur baca file). */
    public function lihat(int $id)
    {
        $row = model(TtdModel::class)->find($id);
        if (! $row) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $f = (new TtdStore())->baca((string) $row['file_path']);
        if ($f === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $path = $f['path'];
        clearstatcache(true, $path);
        if (! is_readable($path)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $body = file_get_contents($path);
        if ($body === false) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setContentType($f['mime'])
            ->setHeader('Content-Disposition', 'inline; filename="ttd-' . $id . '.png"')
            ->setHeader('Content-Length', (string) strlen($body))
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setCache(['max_age' => 86400, 'last_modified' => '@' . filemtime($path)])
            ->setBody($body);
    }

    /** Hapus satu record TTD + filenya. */
    public function hapus(int $id)
    {
        $model = model(TtdModel::class);
        $row   = $model->find($id);
        if ($row) {
            (new TtdStore())->hapus($row['file_path']);
            $model->delete($id);
            return redirect()->back()->with('success', 'Tanda tangan dihapus.');
        }
        return redirect()->back()->with('error', 'Data tidak ditemukan.');
    }

    /** Hapus semua TTD satu ujian (record + file). */
    public function hapusUjian(int $examId)
    {
        $model = model(TtdModel::class);
        $rows  = $model->where('exam_id', $examId)->findAll();
        $store = new TtdStore();
        foreach ($rows as $r) {
            $store->hapus($r['file_path']);
        }
        $model->where('exam_id', $examId)->delete();
        return redirect()->to(site_url('admin/absen?ujian=' . $examId))
            ->with('success', count($rows) . ' tanda tangan ujian dihapus.');
    }
}
