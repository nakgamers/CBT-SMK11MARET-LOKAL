<?= $this->extend('layout/admin') ?>

<?= $this->section('content') ?>

<h1>Absen Tanda Tangan</h1>
<p class="muted"><?= (int) $total ?> tanda tangan &middot; total <?= number_format($totalKB) ?> KB di disk</p>

<form class="filter-row" method="get" action="<?= site_url('admin/absen') ?>">
  <select name="ujian" aria-label="Filter ujian">
    <option value="">Semua ujian</option>
    <?php foreach ($exams as $e): ?>
      <option value="<?= (int) $e['id'] ?>" <?= $f['exam_id'] === (int) $e['id'] ? 'selected' : '' ?>><?= esc($e['nama']) ?><?= trim((string) ($e['ruang'] ?? '')) !== '' ? ' — ' . esc($e['ruang']) : '' ?></option>
    <?php endforeach ?>
  </select>
  <select name="kelas" aria-label="Filter kelas">
    <option value="">Semua kelas</option>
    <?php foreach ($kelas as $k): ?>
      <option value="<?= esc($k) ?>" <?= $f['kelas'] === $k ? 'selected' : '' ?>><?= esc($k) ?></option>
    <?php endforeach ?>
  </select>
  <select name="ruang" aria-label="Filter ruang">
    <option value="">Semua ruang</option>
    <?php foreach ($ruang as $r): ?>
      <option value="<?= esc($r) ?>" <?= $f['ruang'] === $r ? 'selected' : '' ?>><?= esc($r) ?></option>
    <?php endforeach ?>
  </select>
  <input type="date" name="tanggal" value="<?= esc($f['tanggal']) ?>" aria-label="Filter tanggal">
  <input type="search" name="q" value="<?= esc($f['q']) ?>" placeholder="Cari nama / NIS…" aria-label="Cari nama atau NIS">
  <button class="btn btn-sm" type="submit">Terapkan</button>
  <?php if ($f['exam_id']): ?>
    <?php $eksporQ = $f['kelas'] !== '' ? '?kelas=' . urlencode($f['kelas']) : ''; ?>
    <a class="btn btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . $f['exam_id'] . '/excel' . $eksporQ) ?>">&#11015; Export Excel<?= $ruangTerpilih !== '' ? ' — ' . esc($ruangTerpilih) : '' ?></a>
    <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . $f['exam_id'] . '/pdf' . $eksporQ) ?>">&#128196; Export PDF<?= $ruangTerpilih !== '' ? ' — ' . esc($ruangTerpilih) : '' ?></a>
    <button class="btn btn-ghost btn-sm" type="button" onclick="hapusUjian()">Hapus semua TTD ujian ini</button>
  <?php elseif ($ruangExams !== []): ?>
    <?php foreach ($ruangExams as $re): ?>
      <?php $eksporR = $f['kelas'] !== '' ? '?kelas=' . urlencode($f['kelas']) : ''; ?>
      <a class="btn btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . (int) $re['id'] . '/excel' . $eksporR) ?>">&#11015; Export Excel — <?= esc($f['ruang']) ?> (<?= esc($re['nama']) ?>)</a>
      <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . (int) $re['id'] . '/pdf' . $eksporR) ?>">&#128196; Export PDF — <?= esc($f['ruang']) ?> (<?= esc($re['nama']) ?>)</a>
    <?php endforeach ?>
  <?php endif ?>
</form>

<?php if ($semuaRuang !== []): ?>
  <div class="card" style="margin-bottom:1rem">
    <b>Download per ruang</b> <span class="muted">(1 file per ruang — pilih ruang, langsung unduh)</span>
    <div class="btn-row" style="margin-top:.5rem;flex-wrap:wrap">
      <?php foreach ($semuaRuang as $rNama => $rExams): ?>
        <?php foreach ($rExams as $re): ?>
          <?php $eksporR = $f['kelas'] !== '' ? '?kelas=' . urlencode($f['kelas']) : ''; ?>
          <a class="btn btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . (int) $re['id'] . '/excel' . $eksporR) ?>">&#11015; Excel — <?= esc($rNama) ?></a>
          <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . (int) $re['id'] . '/pdf' . $eksporR) ?>">&#128196; PDF — <?= esc($rNama) ?></a>
        <?php endforeach ?>
      <?php endforeach ?>
    </div>
  </div>
<?php endif ?>

<?php if ($rows === []): ?>
  <div class="card"><div class="empty"><span class="big">&#9997;</span>Belum ada tanda tangan.</div></div>
<?php else: ?>
  <div class="selfie-grid">
    <?php foreach ($rows as $r): ?>
      <figure class="selfie-cell">
        <a href="<?= site_url('admin/absen/lihat/' . $r['id']) ?>" class="selfie-open"
           data-full="<?= site_url('admin/absen/lihat/' . $r['id']) ?>"
           data-cap="<?= esc($r['nama'] . ' — ' . $r['nis'] . ' — ' . $r['kelas'] . ' — ' . $r['ujian'] . ' — ' . ($r['ruang'] ?? '-') . ' — ' . tgl_id($r['created_at'], true), 'attr') ?>">
          <img loading="lazy" decoding="async" width="320" height="120" style="background:#fff;object-fit:contain"
               src="<?= site_url('admin/absen/lihat/' . $r['id']) ?>"
               alt="Tanda tangan <?= esc($r['nama'], 'attr') ?>">
        </a>
        <figcaption>
          <b><?= esc($r['nama']) ?></b>
          <span><?= esc($r['nis']) ?> &middot; <?= esc($r['kelas']) ?></span>
          <span class="dim"><?= esc($r['ujian']) ?> &middot; <?= esc($r['ruang'] ?? '-') ?> &middot; <?= tgl_id($r['created_at']) ?> &middot; <?= round($r['file_size'] / 1024) ?> KB</span>
          <form method="post" action="<?= site_url('admin/absen/hapus/' . $r['id']) ?>" class="selfie-del"
                onsubmit="return confirm('Hapus tanda tangan milik <?= esc($r['nama'], 'js') ?>?')">
            <?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit" aria-label="Hapus tanda tangan <?= esc($r['nama'], 'attr') ?>">&#128465;</button>
          </form>
        </figcaption>
      </figure>
    <?php endforeach ?>
  </div>

  <?php if ($pages > 1): ?>
    <div class="pager">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
        <a class="<?= $i === $page ? 'on' : '' ?>" href="<?= site_url('admin/absen?' . http_build_query(array_merge($f, ['hal' => $i]))) ?>"><?= $i ?></a>
      <?php endfor ?>
    </div>
  <?php endif ?>
<?php endif ?>

<!-- lightbox gambar penuh -->
<div class="lightbox" id="lb" hidden>
  <button class="lb-x" type="button" aria-label="Tutup">&times;</button>
  <figure><img id="lbImg" alt="Tanda tangan penuh"><figcaption id="lbCap"></figcaption></figure>
</div>

<form method="post" id="fHapusUjian" action="<?= $f['exam_id'] ? site_url('admin/absen/hapus-ujian/' . $f['exam_id']) : '' ?>" hidden>
  <?= csrf_field() ?>
</form>

<script>
(function () {
  const lb = document.getElementById('lb'), img = document.getElementById('lbImg'), cap = document.getElementById('lbCap');
  document.querySelectorAll('.selfie-open').forEach(a => a.addEventListener('click', e => {
    e.preventDefault();
    img.alt = 'Memuat tanda tangan penuh…';
    img.src = '';
    lb.hidden = false; document.body.style.overflow = 'hidden';
    img.onload = () => { img.alt = 'Tanda tangan penuh'; };
    img.onerror = () => {
      img.alt = 'Tanda tangan penuh gagal dimuat';
      cap.textContent = a.dataset.cap + ' — tanda tangan penuh gagal dimuat';
    };
    img.src = a.dataset.full;
    cap.textContent = a.dataset.cap;
  }));
  function tutup() { lb.hidden = true; img.src = ''; document.body.style.overflow = ''; }
  lb.querySelector('.lb-x').addEventListener('click', tutup);
  lb.addEventListener('click', e => { if (e.target === lb) tutup(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !lb.hidden) tutup(); });

  window.hapusUjian = function () {
    if (confirm('Hapus SEMUA tanda tangan pada ujian ini? Tidak bisa dibatalkan.')) {
      document.getElementById('fHapusUjian').submit();
    }
  };
})();
</script>

<?= $this->endSection() ?>
