/* Carousel banner promo (halaman Pilih Menu): geser manual, titik penanda, dan berganti otomatis tiap beberapa detik. */
(function () {
  const track = document.getElementById('promoTrack');
  const dotsEl = document.getElementById('promoDots');
  if (!track || !dotsEl) return;                       // satu banner saja -> tidak perlu carousel

  const slides = [...track.children];
  const dots = [...dotsEl.children];
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const JEDA = 5000;
  let idx = 0, timer = null, tahan = false;

  const lebar = () => slides[0].getBoundingClientRect().width + (parseFloat(getComputedStyle(track).columnGap) || 0);
  const tandai = i => dots.forEach((d, n) => d.classList.toggle('is-on', n === i));

  function ke(i) {
    idx = (i + slides.length) % slides.length;
    track.scrollTo({ left: idx * lebar(), behavior: reduce ? 'auto' : 'smooth' });
    tandai(idx);
  }

  track.addEventListener('scroll', () => {              // ikuti geseran jari
    const i = Math.round(track.scrollLeft / lebar());
    if (i !== idx && i >= 0 && i < slides.length) { idx = i; tandai(i); }
  }, { passive: true });

  dotsEl.addEventListener('click', e => {
    const n = dots.indexOf(e.target.closest('button'));
    if (n >= 0) { ke(n); mulai(); }
  });

  function mulai() {
    clearInterval(timer);
    if (reduce) return;
    timer = setInterval(() => { if (!tahan && !document.hidden) ke(idx + 1); }, JEDA);
  }

  ['pointerdown', 'touchstart', 'mouseenter', 'focusin'].forEach(ev => track.addEventListener(ev, () => { tahan = true; }, { passive: true }));
  ['pointerup', 'touchend', 'mouseleave', 'focusout'].forEach(ev => track.addEventListener(ev, () => { tahan = false; mulai(); }, { passive: true }));
  window.addEventListener('resize', () => track.scrollTo({ left: idx * lebar() }));

  mulai();
})();
