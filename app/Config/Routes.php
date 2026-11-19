<?php

namespace Config;

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// ---------------------------------------------------------------- siswa (publik + terproteksi)
$routes->get('/', 'Auth::login');
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->get('logout', 'Auth::logout');

$routes->group('siswa', ['filter' => 'studentAuth'], static function ($routes): void {
    $routes->get('/', 'Student::index');
    $routes->get('ujian/(:num)', 'Exam::mulai/$1');
    $routes->get('kerjakan/(:num)', 'Exam::kerjakan/$1');
    $routes->post('jawab/(:num)', 'Exam::jawab/$1');       // AJAX autosave
    $routes->post('pelanggaran/(:num)', 'Exam::pelanggaran/$1'); // anti-cheat visibility
    $routes->post('gangguan-koneksi/(:num)', 'Exam::gangguanKoneksi/$1'); // koneksi
    $routes->post('pause-timer/(:num)', 'Exam::pauseTimer/$1'); // kompensasi waktu koneksi terputus
    $routes->post('selesai/(:num)', 'Exam::selesai/$1');
    $routes->get('hasil/(:num)', 'Exam::hasil/$1');

    // absen selfie
    $routes->get('absen/(:num)', 'Selfie::index/$1');
    $routes->post('absen/(:num)/upload', 'Selfie::upload/$1');   // AJAX
    $routes->get('absen/(:num)/lihat/(:segment)', 'Selfie::lihat/$1/$2'); // nama file divalidasi ketat di controller

    // tanda tangan (pengganti selfie)
    $routes->get('ttd/(:num)', 'Ttd::index/$1');
    $routes->post('ttd/(:num)/upload', 'Ttd::upload/$1');   // AJAX
    $routes->get('ttd/(:num)/lihat/(:segment)', 'Ttd::lihat/$1/$2'); // nama file divalidasi ketat di controller
});

// ---------------------------------------------------------------- API v1 (aplikasi Android, token Bearer)
$routes->group('api/v1', static function ($routes): void {
    $routes->post('auth/login', 'Api\AuthController::login');

    $routes->group('', ['filter' => 'apiAuth'], static function ($routes): void {
        $routes->get('ujian', 'Api\ExamController::daftar');
        $routes->get('ujian/(:num)', 'Api\ExamController::detail/$1');
        $routes->post('ujian/(:num)/mulai', 'Api\ExamController::mulai/$1');
        $routes->get('ujian/(:num)/soal', 'Api\ExamController::soal/$1');
        $routes->post('ujian/(:num)/jawab', 'Api\ExamController::jawab/$1');
        $routes->post('ujian/(:num)/selesai', 'Api\ExamController::selesai/$1');
        $routes->get('ujian/(:num)/hasil', 'Api\ExamController::hasil/$1');
        $routes->post('ujian/(:num)/selfie', 'Api\ExamController::selfie/$1');
        $routes->post('ujian/(:num)/pause-timer', 'Api\ExamController::pauseTimer/$1');
    });
});

// ---------------------------------------------------------------- admin
$routes->get('admin/login', 'Admin\Auth::login');
$routes->post('admin/login', 'Admin\Auth::attempt');
$routes->get('admin/logout', 'Admin\Auth::logout');

$routes->group('admin', ['filter' => 'adminAuth'], static function ($routes): void {
    $routes->get('/', 'Admin\Dashboard::index');

    // siswa
    $routes->get('siswa', 'Admin\Students::index');
    $routes->post('siswa/simpan', 'Admin\Students::simpan');
    $routes->put('siswa/simpan', 'Admin\Students::simpan');
    $routes->patch('siswa/simpan', 'Admin\Students::simpan');
    $routes->post('siswa/hapus/(:num)', 'Admin\Students::hapus/$1');
    $routes->post('siswa/import', 'Admin\Students::import');
    $routes->get('siswa/template', 'Admin\Students::template');
    $routes->post('siswa/reset-token/(:num)', 'Admin\Students::resetToken/$1');
    $routes->get('siswa/kartu', 'Admin\Students::kartu');

    // bank soal
    $routes->get('bank', 'Admin\Banks::index');
    $routes->post('bank/simpan', 'Admin\Banks::simpan');
    $routes->post('bank/hapus/(:num)', 'Admin\Banks::hapus/$1');

    // soal
    $routes->get('soal/(:num)', 'Admin\Questions::index/$1');
    $routes->post('soal/(:num)/simpan', 'Admin\Questions::simpan/$1');
    $routes->post('soal/(:num)/upload-inline', 'Admin\Questions::uploadInline/$1');
    $routes->post('soal/(:num)/hapus/(:num)', 'Admin\Questions::hapus/$1/$2');
    $routes->post('soal/(:num)/import', 'Admin\Questions::import/$1');
    $routes->get('soal/template', 'Admin\Questions::template');

    // ujian
    $routes->get('ujian', 'Admin\Exams::index');
    $routes->post('ujian/simpan', 'Admin\Exams::simpan');
    $routes->post('ujian/hapus/(:num)', 'Admin\Exams::hapus/$1');
    $routes->get('ujian/hasil/(:num)', 'Admin\Exams::hasil/$1');
    $routes->get('ujian/analisis/(:num)', 'Admin\Exams::analisis/$1');
    $routes->get('ujian/jawaban/(:num)/(:num)', 'Admin\Exams::jawaban/$1/$2');
    $routes->get('ujian/nilai-esai/(:num)/(:num)', 'Admin\Exams::nilaiEsai/$1/$2');
    $routes->post('ujian/nilai-esai/(:num)/(:num)', 'Admin\Exams::simpanNilaiEsai/$1/$2');
    $routes->get('ujian/export/(:num)', 'Admin\Exams::export/$1');
    $routes->post('ujian/reset/(:num)', 'Admin\\Exams::resetAttempt/$1');
    $routes->post('ujian/reset-all/(:num)', 'Admin\\Exams::resetAllAttempts/$1');

    // absen selfie
    $routes->get('absen', 'Admin\Selfie::index');
    $routes->get('absen/lihat/(:num)/full', 'Admin\Selfie::lihat/$1/full');
    $routes->get('absen/lihat/(:num)', 'Admin\Selfie::lihat/$1');
    $routes->post('absen/hapus/(:num)', 'Admin\Selfie::hapus/$1');
    $routes->post('absen/hapus-ujian/(:num)', 'Admin\Selfie::hapusUjian/$1');

    // daftar hadir (tanda tangan)
    $routes->get('ujian/daftar-hadir/(:num)', 'Admin\DaftarHadir::index/$1');
    $routes->get('ujian/daftar-hadir/(:num)/excel', 'Admin\DaftarHadir::exportExcel/$1');
    $routes->get('ujian/daftar-hadir/(:num)/pdf', 'Admin\DaftarHadir::exportPdf/$1');
    $routes->get('ujian/daftar-hadir/(:num)/print', 'Admin\DaftarHadir::print/$1');
    $routes->get('ujian/daftar-hadir/ttd/(:num)', 'Admin\DaftarHadir::lihat/$1');

    // akun admin sendiri
    $routes->get('akun', 'Admin\Akun::index');
    $routes->post('akun/password', 'Admin\Akun::password');
});
