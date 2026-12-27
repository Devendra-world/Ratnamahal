// RatnaMahal 3D Jewellery Advertisement & Lightweight Gold Particles
document.addEventListener('DOMContentLoaded', () => {
  const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const stage = document.getElementById('ad3dStage');
  const frame = document.getElementById('ad3dFrame');

  if (stage && frame && !prefersReduced) {
    stage.addEventListener('mousemove', (e) => {
      const rect = frame.getBoundingClientRect();
      const x = (e.clientX - rect.left) / rect.width;
      const y = (e.clientY - rect.top) / rect.height;
      const rotateY = (x - 0.5) * 14;
      const rotateX = (0.5 - y) * 10;
      frame.style.transform = `rotateX(${rotateX.toFixed(2)}deg) rotateY(${rotateY.toFixed(2)}deg) translateZ(8px)`;
      frame.style.setProperty('--mx', `${(x * 100).toFixed(1)}%`);
      frame.style.setProperty('--my', `${(y * 100).toFixed(1)}%`);
    });
    stage.addEventListener('mouseleave', () => {
      frame.style.transform = 'rotateX(0deg) rotateY(0deg) translateZ(0px)';
    });
  }

  // Floating gold shimmer particles (paused when offscreen or tab hidden)
  const canvas = document.getElementById('goldParticlesCanvas');
  if (canvas && !prefersReduced) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    let width = 0;
    let height = 0;
    let rafId = null;
    let isVisibleInViewport = true;
    let resizeTimer = null;
    const particles = [];

    const resize = () => {
      width = canvas.width = canvas.offsetWidth || 0;
      height = canvas.height = canvas.offsetHeight || 0;
    };
    resize();
    window.addEventListener('resize', () => {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(resize, 150);
    }, { passive: true });

    const count = window.innerWidth < 768 ? 18 : 30;
    for (let i = 0; i < count; i++) {
      particles.push({
        x: Math.random() * (width || 1200),
        y: Math.random() * (height || 600),
        r: 1 + Math.random() * 2.2,
        vy: -0.15 - Math.random() * 0.35,
        vx: (Math.random() - 0.5) * 0.25,
        a: 0.2 + Math.random() * 0.55
      });
    }

    const stopLoop = () => {
      if (rafId !== null) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
    };

    const tick = () => {
      if (!isVisibleInViewport || document.hidden || width <= 0 || height <= 0) {
        rafId = null;
        return;
      }
      ctx.clearRect(0, 0, width, height);
      for (const p of particles) {
        p.x += p.vx;
        p.y += p.vy;
        if (p.y < -10) { p.y = height + 10; p.x = Math.random() * width; }
        if (p.x < 0) p.x = width;
        if (p.x > width) p.x = 0;
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
        ctx.fillStyle = `rgba(226, 192, 120, ${p.a})`;
        ctx.fill();
      }
      rafId = requestAnimationFrame(tick);
    };

    const startLoop = () => {
      if (rafId === null && isVisibleInViewport && !document.hidden) {
        rafId = requestAnimationFrame(tick);
      }
    };

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver((entries) => {
        const entry = entries[0];
        isVisibleInViewport = Boolean(entry && entry.isIntersecting);
        if (isVisibleInViewport) {
          startLoop();
        } else {
          stopLoop();
        }
      }, { threshold: 0.01 });
      observer.observe(canvas);
    }

    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        stopLoop();
      } else {
        startLoop();
      }
    });

    startLoop();
  }
});
