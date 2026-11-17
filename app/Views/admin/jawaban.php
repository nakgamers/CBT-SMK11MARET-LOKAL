<?= $this->extend('layout/admin') ?>

<?= $this->section('content') ?>

<div class="page-head">
  <div>
    <h1><?= esc($siswa['nama']) ?></h1>
    <p class="muted mb0">
      <span class="mono"><?= esc($siswa['nis']) ?></span> &middot; <?= esc($siswa['kelas']) ?> &middot;
      <?= esc($exam['nama']) ?>
    </p>
  </div>
  <div class="btn-row">
    <?php if (! empty($attempt['perlu_penilaian'])): ?>
      <a class="btn btn-sm" href="<?= site_url('admin/ujian/nilai-esai/' . $exam['id'] . '/' . (int) $siswa['id']) ?>">&#9998; Nilai Esai</a>
    <?php endif ?>
    <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/ujian/hasil/' . $exam['id']) ?>">&larr; Daftar Nilai</a>
  </div>
</div>

<?php
    $selesai = $attempt['status'] === 'selesai';

    // poin bobot: dipakai di ringkasan agar guru bisa mengaudit angka nilainya
    $poin = $totalBobot = 0;
    foreach ($daftar as $d) {
        $totalBobot += (int) $d['bobot'];
        if (($d['tipe'] ?? 'pg') === 'esai') {
            if (! empty($d['dinilai'])) {
                $poin += (float) $d['nilai'];
            }
        } elseif ($d['benar'] === true) {
            $poin += (int) $d['bobot'];
        }
    }
    $adaEsai = array_filter($daftar, static fn ($d) => ($d['tipe'] ?? 'pg') === 'esai') !== [];
?>

<div class="stats">
  <div class="stat"><div class="ic">&#127942;</div><div>
    <b><?= ! $selesai ? '–' : ($attempt['skor'] === null ? 'Menunggu' : number_format((float) $attempt['skor'], 2, ',', '.')) ?></b><span>Nilai<?= $attempt['skor'] === null && $selesai ? ' (menunggu penilaian esai)' : '' ?></span>
  </div></div>
  <div class="stat"><div class="ic">&#9989;</div><div><b><?= (int) $attempt['benar'] ?></b><span>Benar</span></div></div>
  <div class="stat"><div class="ic">&#10060;</div><div><b><?= (int) $attempt['salah'] ?></b><span>Salah</span></div></div>
  <div class="stat"><div class="ic">&#9711;</div><div><b><?= (int) $attempt['kosong'] ?></b><span>Kosong</span></div></div>
</div>

<div class="card">
  <div class="card-head"><h2>Ringkasan Pengerjaan</h2></div>
  <div class="card-body">
    <table class="tbl tbl-kv small">
      <tr><th style="width:34%">Ujian</th><td><?= esc($exam['nama']) ?> &middot; <?= esc($exam['bank_mapel'] ?? '-') ?></td></tr>
      <tr><th>Mulai mengerjakan</th><td><?= tgl_id($attempt['started_at']) ?></td></tr>
      <tr><th>Batas waktu peserta</th><td><?= tgl_id($attempt['deadline_at']) ?></td></tr>
      <tr><th>Dikumpulkan</th><td>
        <?= $attempt['submitted_at'] ? tgl_id($attempt['submitted_at']) : '<span class="dim">belum dikumpulkan</span>' ?>
      </td></tr>
      <tr><th>Skor mentah</th><td>
        <?= (int) $attempt['benar'] ?> benar dari <?= count($daftar) ?> soal
        <?php if ($totalBobot > 0): ?>
          &middot; <?= $poin ?>/<?= $totalBobot ?> poin bobot
        <?php endif ?>
      </td></tr>
    </table>
  </div>
</div>

<?php if (! $selesai): ?>
  <div class="alert alert-warn">
    Siswa ini <b>masih mengerjakan</b>. Jawaban di bawah adalah kondisi tersimpan
    saat ini dan status benar/salah dihitung sementara &mdash; nilai resmi baru
    ditetapkan setelah dikumpulkan.
  </div>
<?php endif ?>

<div class="card">
  <div class="card-head">
    <h2>Jawaban per Nomor</h2>
    <span class="small dim"><?= count($daftar) ?> soal &middot; urutan sesuai yang dilihat siswa</span>
  </div>

  <?php if ($daftar === []): ?>
    <div class="empty">Tidak ada soal yang tercatat untuk attempt ini.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="tbl">
        <thead><tr>
          <th class="center">No</th>
          <th>Soal</th>
          <th class="center">Jawaban</th>
          <th class="center">Kunci</th>
          <th class="center">Hasil</th>
          <th class="center">Bobot</th>
        </tr></thead>
        <tbody>
        <?php foreach ($daftar as $d): ?>
          <tr>
            <td class="center"><b><?= (int) $d['no'] ?></b></td>
            <td style="min-width:300px">
              <div class="small"><?= esc(mb_strimwidth(cbt_soal_ringkas($d['teks']), 0, 120, '…')) ?></div>
              <?php if (($d['tipe'] ?? 'pg') === 'esai'): ?>
                <span class="badge badge-belum">Esai</span>
                <?php if (! empty($d['jawaban_teks'])): ?>
                  <div class="small" style="margin-top:.35rem;white-space:pre-wrap"><?= esc(mb_strimwidth((string) $d['jawaban_teks'], 0, 300, '…')) ?></div>
                <?php else: ?>
                  <div class="small dim" style="margin-top:.35rem">Tidak dijawab.</div>
                <?php endif ?>
              <?php else: ?>
              <div class="opsi-mini">
                <?php foreach (\App\Models\QuestionModel::OPSI as $k): ?>
                  <?php
                      $isiOpsi = cbt_soal_ringkas((string) ($d['opsi_' . strtolower($k)] ?? ''));
                      $kelas   = 'o';
                      if ($k === $d['kunci']) {
                          $kelas .= ' kunci';
                      }
                      if ($d['jawaban'] !== null && strtoupper((string) $d['jawaban']) === $k) {
                          $kelas .= ' dipilih';
                      }
                  ?>
                  <span class="<?= $kelas ?>"><b><?= $k ?>.</b> <?= esc(mb_strimwidth($isiOpsi, 0, 24, '…')) ?></span>
                <?php endforeach ?>
              </div>
              <?php endif ?>
              <?php if ($d['ragu']): ?><span class="badge badge-belum">ditandai ragu</span><?php endif ?>
            </td>
            <td class="center">
              <?php if (($d['tipe'] ?? 'pg') === 'esai'): ?>
                <span class="dim">–</span>
              <?php elseif ($d['jawaban'] === null || $d['jawaban'] === ''): ?>
                <span class="dim" title="Tidak dijawab">–</span>
              <?php else: ?>
                <span class="mono"><b><?= esc(strtoupper($d['jawaban'])) ?></b></span>
              <?php endif ?>
            </td>
            <td class="center mono"><?= ($d['tipe'] ?? 'pg') === 'esai' ? '–' : esc($d['kunci']) ?></td>
            <td class="center">
              <?php if (($d['tipe'] ?? 'pg') === 'esai'): ?>
                <?php if (empty($d['jawaban_teks'])): ?>
                  <span class="badge badge-nonaktif">&#9711; Kosong</span>
                <?php elseif (! empty($d['dinilai'])): ?>
                  <span class="badge badge-berlangsung">Nilai <?= esc((string) $d['nilai']) ?> / <?= (int) $d['bobot'] ?></span>
                <?php else: ?>
                  <span class="badge badge-belum">Belum dinilai</span>
                <?php endif ?>
              <?php elseif ($d['benar'] === null): ?>
                <span class="badge badge-nonaktif">&#9711; Kosong</span>
              <?php elseif ($d['benar']): ?>
                <span class="badge badge-berlangsung">&#10003; Benar</span>
              <?php else: ?>
                <span class="badge badge-lewat">&#10007; Salah</span>
              <?php endif ?>
            </td>
            <td class="center dim"><?= (int) $d['bobot'] ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
  <?php endif ?>
</div>

<?= $this->endSection() ?>
