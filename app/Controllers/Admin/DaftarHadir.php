<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\ResultExport;
use App\Libraries\TtdStore;
use App\Models\ExamModel;
use App\Models\TtdModel;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

/**
 * Daftar hadir peserta ujian (tanda tangan).
 *
 * Isi daftar: SEMUA siswa aktif peserta ujian di kelas yang dipilih —
 * yang belum tanda tangan tetap masuk, kolom TTD-nya kosong.
 * Ekspor per kelas: Excel (gambar TTD ditempel di sel) dan PDF (siap print).
 */
class DaftarHadir extends BaseController
{
    /** Halaman daftar hadir + filter kelas. */
    public function index(int $examId)
    {
        $ctx = $this->konteks($examId);
        if ($ctx === null) {
            return redirect()->to(site_url('admin/ujian'))->with('error', 'Ujian tidak ditemukan.');
        }

        return view('admin/daftar_hadir', [
            'title'       => 'Daftar Hadir — ' . $ctx['exam']['nama'],
            'exam'        => $ctx['exam'],
            'daftar'      => $ctx['daftar'],
            'kelas'       => $ctx['kelas'],
            'daftarKelas' => $ctx['daftarKelas'],
            'tanggal'     => $this->tanggalPanjang($ctx['exam']['mulai_at']),
        ]);
    }

    /** Sajikan gambar TTD satu record untuk admin (thumbnail di tabel). */
    public function lihat(int $ttdId)
    {
        $row = model(TtdModel::class)->find($ttdId);
        if (! $row) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $f = (new TtdStore())->baca((string) $row['file_path']);
        if ($f === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setContentType($f['mime'])
            ->setHeader('Content-Disposition', 'inline; filename="ttd-' . $ttdId . '.png"')
            ->setBody(file_get_contents($f['path']));
    }

    /** Ekspor Excel per kelas: judul + TTD ditempel sebagai gambar. */
    public function exportExcel(int $examId)
    {
        $ctx = $this->konteks($examId);
        if ($ctx === null) {
            return redirect()->to(site_url('admin/ujian'))->with('error', 'Ujian tidak ditemukan.');
        }
        if ($ctx['daftar'] === []) {
            return redirect()->to(site_url('admin/ujian/daftar-hadir/' . $examId))
                ->with('error', 'Belum ada peserta pada kelas tersebut.');
        }

        $exam  = $ctx['exam'];
        $kelas = $ctx['kelas'];
        $ruang = trim((string) ($exam['ruang'] ?? ''));

        $ss    = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('Daftar Hadir');

        // kop judul
        $sheet->mergeCells('A1:E1');
        $sheet->setCellValue('A1', 'DAFTAR HADIR PESERTA UJIAN SAT');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal('center');
        $sheet->setCellValue('A2', 'Tanggal: ' . $this->tanggalPanjang($exam['mulai_at']));
        $sheet->setCellValue('A3', 'Mata Pelajaran: ' . ($exam['bank_mapel'] ?? '-'));
        $sheet->setCellValue('A4', 'Kelas: ' . ($kelas !== '' ? $kelas : 'Semua kelas')
            . '   Ruang: ' . ($ruang !== '' ? $ruang : '-'));

        // header kolom
        $header = ['No', 'No Peserta', 'Nama', 'Ruang', 'TTD'];
        $sheet->fromArray($header, null, 'A6');
        $sheet->getStyle('A6:E6')->getFont()->setBold(true);
        $sheet->getStyle('A6:E6')->getBorders()->getAllBorders()->setBorderStyle('thin');
        $sheet->getStyle('A6:E6')->getAlignment()->setHorizontal('center');

        $store = new TtdStore();
        $baris = 7;
        foreach ($ctx['daftar'] as $i => $r) {
            $sheet->setCellValue('A' . $baris, $i + 1);
            $sheet->setCellValueExplicit('B' . $baris, (string) $r['nis'], 's');
            $sheet->setCellValue('C' . $baris, (string) $r['nama']);
            $sheet->setCellValue('D' . $baris, $ruang !== '' ? $ruang : (string) $r['kelas']);
            $sheet->getStyle('A' . $baris . ':E' . $baris)->getBorders()->getAllBorders()->setBorderStyle('thin');
            $sheet->getRowDimension($baris)->setRowHeight(45);

            // TTD ditempel sebagai gambar di kolom E
            if (! empty($r['file_path'])) {
                $abs = $store->path((string) $r['file_path']);
                if ($abs !== null) {
                    $gambar = new Drawing();
                    $gambar->setPath($abs);
                    $gambar->setCoordinates('E' . $baris);
                    $gambar->setWidth(120);
                    $gambar->setHeight(35);
                    $gambar->setResizeProportional(false);
                    $gambar->setOffsetX(5);
                    $gambar->setOffsetY(5);
                    $gambar->setWorksheet($sheet);
                }
            }
            $baris++;
        }

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(16);
        $sheet->getColumnDimension('C')->setWidth(32);
        $sheet->getColumnDimension('D')->setWidth(16);
        $sheet->getColumnDimension('E')->setWidth(22);

        $nama = 'daftar-hadir-' . ResultExport::slug($exam['nama'])
            . ($kelas !== '' ? '-' . ResultExport::slug($kelas) : '') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nama . '"');
        header('Cache-Control: max-age=0');
        (new XlsxWriter($ss))->save('php://output');
        exit;
    }

    /** Ekspor PDF per kelas (landscape A4, siap print). */
    public function exportPdf(int $examId)
    {
        $ctx = $this->konteks($examId);
        if ($ctx === null) {
            return redirect()->to(site_url('admin/ujian'))->with('error', 'Ujian tidak ditemukan.');
        }
        if ($ctx['daftar'] === []) {
            return redirect()->to(site_url('admin/ujian/daftar-hadir/' . $examId))
                ->with('error', 'Belum ada peserta pada kelas tersebut.');
        }

        // TTD sebagai data-URI (coretan ditebalkan) supaya Dompdf bisa
        // merendernya tanpa akses file
        $daftar = $this->denganTtd($ctx['daftar']);

        $html = view('admin/daftar_hadir_pdf', [
            'exam'    => $ctx['exam'],
            'daftar'  => $daftar,
            'kelas'   => $ctx['kelas'],
            'tanggal' => $this->tanggalPanjang($ctx['exam']['mulai_at']),
        ]);

        $pdf = new Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        $nama = 'daftar-hadir-' . ResultExport::slug($ctx['exam']['nama'])
            . ($ctx['kelas'] !== '' ? '-' . ResultExport::slug($ctx['kelas']) : '') . '.pdf';

        return $this->response
            ->setContentType('application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $nama . '"')
            ->setBody($pdf->output());
    }

    /** Halaman HTML siap print (dipakai bila PDF tidak tersedia / tombol Print). */
    public function print(int $examId)
    {
        $ctx = $this->konteks($examId);
        if ($ctx === null) {
            return redirect()->to(site_url('admin/ujian'))->with('error', 'Ujian tidak ditemukan.');
        }

        $daftar = $this->denganTtd($ctx['daftar']);

        return view('admin/daftar_hadir_print', [
            'title'   => 'Daftar Hadir — ' . $ctx['exam']['nama'],
            'exam'    => $ctx['exam'],
            'daftar'  => $daftar,
            'kelas'   => $ctx['kelas'],
            'tanggal' => $this->tanggalPanjang($ctx['exam']['mulai_at']),
        ]);
    }


    /**
     * Tempel data-URI TTD ke tiap baris daftar, dengan coretan DITEBALKAN.
     * TTD digambar tipis di canvas (garis ~2,5px) lalu dikecilkan saat
     * dicetak — tanpa penebalan, coretannya nyaris hilang. Dilasi 3x3:
     * tiap piksel gelap ikut menggelapkan tetangga 1px di sekelilingnya.
     */
    private function denganTtd(array $daftar): array
    {
        $store = new TtdStore();
        foreach ($daftar as &$r) {
            $r['ttd_data'] = null;
            if (! empty($r['file_path'])) {
                $abs = $store->path((string) $r['file_path']);
                if ($abs !== null) {
                    $bin = (string) file_get_contents($abs);
                    $r['ttd_data'] = 'data:image/png;base64,' . base64_encode($this->tebalkanTtd($bin));
                }
            }
        }
        unset($r);

        return $daftar;
    }

    /** Dilasi 3x3 pada PNG TTD berlatar putih; gagal baca -> kembalikan asli. */
    private function tebalkanTtd(string $bin): string
    {
        $src = @imagecreatefromstring($bin);
        if ($src === false) {
            return $bin;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        $putih = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $w, $h, $putih);
        $hitam = imagecolorallocate($dst, 17, 24, 39);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($src, $x, $y);
                // coretan canvas hitam di atas putih: gelap = ada coretan
                if ((($c >> 16) & 0xFF) + (($c >> 8) & 0xFF) + ($c & 0xFF) < 540) {
                    imagefilledrectangle($dst, $x - 1, $y - 1, $x + 1, $y + 1, $hitam);
                }
            }
        }
        imagedestroy($src);
        ob_start();
        imagepng($dst, null, 6);
        $out = (string) ob_get_clean();
        imagedestroy($dst);

        return $out !== '' ? $out : $bin;
    }

    // ------------------------------------------------------------------ util

    /**
     * @return ?array{exam:array,daftar:list<array>,kelas:string,daftarKelas:list<string>}
     */
    private function konteks(int $examId): ?array
    {
        $exam = model(ExamModel::class)->withBank($examId);
        if (! $exam) {
            return null;
        }

        $kelas = trim((string) ($this->request->getGet('kelas') ?? ''));
        $model = model(TtdModel::class);
        $daftarKelas = $model->daftarKelas($examId);
        if ($kelas !== '' && ! in_array($kelas, $daftarKelas, true)) {
            $kelas = '';
        }

        return [
            'exam'        => $exam,
            'daftar'      => $model->daftarHadir($examId, $kelas),
            'kelas'       => $kelas,
            'daftarKelas' => $daftarKelas,
        ];
    }

    /** "2026-11-19 07:30:00" -> "19 November 2026" */
    private function tanggalPanjang(?string $sql): string
    {
        if (! $sql) {
            return '-';
        }
        $ts = strtotime($sql);
        if (! $ts) {
            return '-';
        }
        $bulan = [
            '', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];

        return date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }
}
