<?= $this->extend('layout/student') ?>

<?= $this->section('content') ?>

<div class="card selfie-card">
  <div class="card-head"><h2>Tanda Tangan</h2></div>
  <div class="card-body">
    <p class="muted" style="margin-top:0"><?= esc($exam['nama']) ?> &middot; <?= esc($siswa['nama']) ?> (<?= esc($siswa['nis']) ?>)</p>

    <?php if ($sudah): ?>
      <div class="alert alert-ok">Tanda tangan Anda sudah tersimpan. Silakan lanjut mengerjakan ujian.</div>
      <div class="selfie-preview">
        <img src="<?= site_url('siswa/ttd/' . $exam['id'] . '/lihat/' . $sudah['file_path']) ?>" alt="Tanda tangan Anda" style="background:#fff">
      </div>
      <div class="btn-row">
        <a class="btn" href="<?= site_url('siswa/ujian/' . $exam['id']) ?>">Lanjut ke Ujian &rarr;</a>
        <button class="btn btn-ghost" type="button" id="btnUlang">Tanda Tangan Ulang</button>
      </div>
    <?php endif ?>

    <div id="areaTtd" <?= $sudah ? 'hidden' : '' ?>>
      <div class="alert alert-warn">
        Gambar tanda tangan Anda di kotak bawah ini (pakai jari atau mouse). Tanda tangan ini menjadi bukti kehadiran Anda pada ujian ini.
      </div>

      <canvas id="cv" width="600" height="220"
        style="width:100%;height:auto;border:1px solid var(--line);border-radius:12px;background:#fff;touch-action:none;cursor:crosshair"></canvas>

      <div class="btn-row" style="margin-top:.8rem">
        <button class="btn" type="button" id="btnKirim">Simpan &amp; Mulai Ujian</button>
        <button class="btn btn-ghost" type="button" id="btnHapus">Hapus</button>
      </div>
      <p class="muted small" id="statusTxt"></p>
    </div>
  </div>
</div>

<script>
(function () {
  'use strict';
  const examId    = <?= (int) $exam['id'] ?>;
  const urlUp     = '<?= site_url('siswa/ttd/' . $exam['id'] . '/upload') ?>';
  const urlLanjut = '<?= site_url('siswa/kerjakan/' . $exam['id']) ?>' + <?= $tokenUjian !== '' ? json_encode('?token=' . rawurlencode($tokenUjian)) : '""' ?>;
  const CSRF = { name: <?= json_encode(csrf_token()) ?>, hash: <?= json_encode(csrf_hash()) ?> };

  const cv = document.getElementById('cv'),
        ctx = cv.getContext('2d'),
        statusTxt = document.getElementById('statusTxt'),
        btnKirim = document.getElementById('btnKirim'),
        area = document.getElementById('areaTtd');
  ctx.lineWidth = 2.5;
  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';
  ctx.strokeStyle = '#111827';

  let menggambar = false, adaCoretan = false;
  let lastX = 0, lastY = 0;

  function pos(e) {
    const r = cv.getBoundingClientRect();
    return [ (e.clientX - r.left) * (cv.width / r.width), (e.clientY - r.top) * (cv.height / r.height) ];
  }
  cv.addEventListener('pointerdown', e => {
    e.preventDefault();
    cv.setPointerCapture(e.pointerId);
    [lastX, lastY] = pos(e);
    menggambar = true;
  });
  cv.addEventListener('pointermove', e => {
    if (! menggambar) return;
    e.preventDefault();
    const [x, y] = pos(e);
    ctx.beginPath();
    ctx.moveTo(lastX, lastY);
    ctx.lineTo(x, y);
    ctx.stroke();
    lastX = x; lastY = y;
    adaCoretan = true;
  });
  const berhenti = () => { menggambar = false; };
  cv.addEventListener('pointerup', berhenti);
  cv.addEventListener('pointercancel', berhenti);

  document.getElementById('btnHapus').addEventListener('click', () => {
    ctx.clearRect(0, 0, cv.width, cv.height);
    adaCoretan = false;
    statusTxt.textContent = '';
  });

  const btnUlang = document.getElementById('btnUlang');
  if (btnUlang) {
    btnUlang.addEventListener('click', () => {
      area.hidden = false;
      const savedPreview = document.querySelector('.selfie-preview');
      if (savedPreview) savedPreview.hidden = true;
    });
  }

  btnKirim.addEventListener('click', () => {
    if (! adaCoretan) {
      statusTxt.textContent = 'Gambar dulu tanda tangan Anda.';
      return;
    }
    btnKirim.disabled = true;
    statusTxt.textContent = 'Mengirim…';
    const fd = new FormData();
    fd.append('ttd', cv.toDataURL('image/png'));
    fd.append(CSRF.name, CSRF.hash);
    fetch(urlUp, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(async r => {
        const text = await r.text();
        let d;
        try { d = JSON.parse(text); } catch (_) {
          throw new Error(r.status === 403 ? 'Sesi login sudah habis. Muat ulang halaman dan coba lagi.' : 'Respons server tidak valid (' + r.status + ').');
        }
        if (! r.ok || ! d.ok) throw new Error(d.error || 'Tanda tangan ditolak server.');
        return d;
      })
      .then(d => {
        statusTxt.textContent = 'Tersimpan (' + d.kb + ' KB). Melanjutkan…';
        setTimeout(() => { location.href = urlLanjut; }, 600);
      })
      .catch(e => { btnKirim.disabled = false; statusTxt.textContent = 'Gagal: ' + e.message; });
  });
})();
</script>

<?= $this->endSection() ?>
