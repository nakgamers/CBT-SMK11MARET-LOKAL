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
    <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/ujian/jawaban/' . $exam['id'] . '/' . (int) $siswa['id']) ?>">&larr; Jawaban Siswa</a>
    <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/ujian/hasil/' . $exam['id']) ?>">Daftar Nilai</a>
  </div>
</div>

<?php
    // Poin PG sudah ditetapkan saat finalisasi; poin esai dihitung dari nilai yang diinput di sini.
    $poinPg = $poinEsai = $totalBobot = 0;
    foreach ($esai as $e) {
        $totalBobot += (int) $e['bobot'];
        if ($e['dinilai']) {
            $poinEsai += (float) $e['nilai'];
        }
    }
?>

<div class="stats">
  <div class="stat"><div class="ic">&#127942;</div><div>
    <b><?= $attempt['skor'] === null ? 'Menunggu' : number_format((float) $attempt['skor'], 2, ',', '.') ?></b><span>Nilai akhir</span>
  </div></div>
  <div class="stat"><div class="ic">&#9989;</div><div><b><?= (int) $attempt['benar'] ?></b><span>PG benar</span></div></div>
  <div class="stat"><div class="ic">&#9998;</div><div><b><?= count(array_filter($esai, static fn ($e) => $e['dinilai'])) ?> / <?= count($esai) ?></b><span>Esai dinilai</span></div></div>
</div>

<?php if ($attempt['skor'] === null): ?>
  <div class="alert alert-warn">
    Nilai akhir masih <b>menunggu penilaian</b> — skor baru terbit setelah
    <b>semua</b> soal esai di bawah diberi nilai.
  </div>
<?php endif ?>

<div class="card">
  <div class="card-head"><h2>Penilaian Esai</h2><span class="small dim"><?= count($esai) ?> soal esai</span></div>
  <div class="card-body">
    <form method="post" action="<?= site_url('admin/ujian/nilai-esai/' . $exam['id'] . '/' . (int) $siswa['id']) ?>">
      <?= csrf_field() ?>
      <?php foreach ($esai as $e): ?>
        <div class="field" style="border-bottom:1px solid var(--line);padding-bottom:1rem;margin-bottom:1rem">
          <div class="small muted">Soal <?= (int) $e['no'] ?> &middot; bobot <?= (int) $e['bobot'] ?></div>
          <div style="margin:.4rem 0 .7rem"><?= cbt_render_soal($e['teks']) ?></div>
          <?php if ($e['jawaban_teks'] === null || trim((string) $e['jawaban_teks']) === ''): ?>
            <div class="empty small">Siswa tidak menjawab soal ini.</div>
          <?php else: ?>
            <blockquote style="margin:.3rem 0 .7rem;padding:.6rem .8rem;background:var(--soft);border-left:3px solid var(--brand);white-space:pre-wrap"><?= esc($e['jawaban_teks']) ?></blockquote>
          <?php endif ?>
          <label for="nilai-<?= (int) $e['id'] ?>">Nilai (0&ndash;<?= (int) $e['bobot'] ?>)</label>
          <input type="number" id="nilai-<?= (int) $e['id'] ?>" name="nilai[<?= (int) $e['id'] ?>]"
                 min="0" max="<?= (int) $e['bobot'] ?>" step="0.5"
                 value="<?= $e['dinilai'] ? esc((string) $e['nilai']) : '' ?>"
                 <?= ($e['jawaban_teks'] === null || trim((string) $e['jawaban_teks']) === '') ? 'disabled' : '' ?>
                 placeholder="Belum dinilai">
          <?php if ($e['dinilai']): ?><span class="badge badge-selesai">Sudah dinilai</span><?php endif ?>
        </div>
      <?php endforeach ?>
      <div class="btn-row">
        <button class="btn" type="submit">Simpan Nilai Esai</button>
        <a class="btn btn-ghost" href="<?= site_url('admin/ujian/jawaban/' . $exam['id'] . '/' . (int) $siswa['id']) ?>">Batal</a>
      </div>
      <p class="hint">Skor akhir dihitung ulang otomatis: (poin PG + poin esai) &divide; total bobot &times; 100.</p>
    </form>
  </div>
</div>

<?= $this->endSection() ?>
