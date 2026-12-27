import React, { useEffect, useRef, useState } from 'react';
import { CAMPAIGN_IMAGES } from '../data/jewelleryData';

interface Props {
  onSelectCategory: (category: string) => void;
}

export const JewelryAd3D: React.FC<Props> = ({ onSelectCategory }) => {
  const frameRef = useRef<HTMLDivElement>(null);
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const [tilt, setTilt] = useState({ rx: 0, ry: 0, mx: 50, my: 35 });

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    let animId = 0;
    const resize = () => {
      canvas.width = canvas.offsetWidth;
      canvas.height = canvas.offsetHeight;
    };
    resize();
    window.addEventListener('resize', resize);

    const particles = Array.from({ length: 34 }, () => ({
      x: Math.random() * (canvas.width || 1200),
      y: Math.random() * (canvas.height || 600),
      r: 1 + Math.random() * 2.2,
      vy: -0.18 - Math.random() * 0.35,
      vx: (Math.random() - 0.5) * 0.25,
      a: 0.22 + Math.random() * 0.55,
    }));

    const render = () => {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      for (const p of particles) {
        p.x += p.vx;
        p.y += p.vy;
        if (p.y < -10) {
          p.y = canvas.height + 10;
          p.x = Math.random() * canvas.width;
        }
        if (p.x < 0) p.x = canvas.width;
        if (p.x > canvas.width) p.x = 0;
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
        ctx.fillStyle = `rgba(226, 192, 120, ${p.a})`;
        ctx.fill();
      }
      animId = requestAnimationFrame(render);
    };
    animId = requestAnimationFrame(render);

    return () => {
      cancelAnimationFrame(animId);
      window.removeEventListener('resize', resize);
    };
  }, []);

  const handlePointerMove = (e: React.PointerEvent<HTMLDivElement>) => {
    const el = frameRef.current;
    if (!el) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const rect = el.getBoundingClientRect();
    const x = (e.clientX - rect.left) / rect.width;
    const y = (e.clientY - rect.top) / rect.height;
    setTilt({
      rx: (0.5 - y) * 11,
      ry: (x - 0.5) * 14,
      mx: x * 100,
      my: y * 100,
    });
  };

  const hotspots = [
    { title: 'Layered Royal Haram', meta: '22K Polki & Pearl Cascading Collar', category: 'Gold Necklaces' },
    { title: 'Temple Dome Jhumkas', meta: 'Ruby Cabochon & Hand-Strung Drops', category: 'Gold Earrings' },
    { title: 'Nakshi Kada Stack', meta: 'Deeply Carved Heritage Gold Bangles', category: 'Gold Bangles' },
    { title: 'Maang Tikka & Ring', meta: 'Matched Bridal Forehead & Finger Suite', category: 'Gold Rings' },
  ];

  return (
    <section
      className="relative overflow-hidden py-20 text-[#FFFDF9]"
      style={{ background: 'radial-gradient(circle at 75% 40%, #4A0E1B 0%, #231410 65%, #160C09 100%)' }}
    >
      <canvas ref={canvasRef} className="pointer-events-none absolute inset-0 h-full w-full opacity-75" />
      <div className="relative z-10 mx-auto grid max-w-[min(92vw,1680px)] items-center gap-12 px-6 lg:grid-cols-2">
        <div>
          <p className="mb-3 text-xs font-medium tracking-[0.14em] uppercase text-[#E2C078]">
            Royal Bridal Showcase
          </p>
          <h2 className="font-display text-4xl leading-tight font-semibold text-balance sm:text-5xl">
            The Maharani Parure — Sculpted in Living Gold Light
          </h2>
          <p className="mt-4 max-w-[52ch] text-base text-[#FFFDF9]/80">
            Glide across the portrait stage to inspect how hand-beaten gold filigree, pearl drops, and Nakshi reliefs catch directional spotlighting. Every piece in our signature bridal edit is crafted in both 22K gold and high-micron imitation finish.
          </p>

          <div className="mt-8 grid gap-3.5 sm:grid-cols-2">
            {hotspots.map((item) => (
              <button
                key={item.title}
                type="button"
                onClick={() => onSelectCategory(item.category)}
                className="rounded-lg border border-[#E2C078]/25 bg-[#FFFDF9]/5 p-4 text-left transition-transform duration-200 hover:-translate-y-0.5 hover:border-[#C89B3C]"
              >
                <div className="text-sm font-semibold text-[#E2C078]">{item.title}</div>
                <div className="mt-1 text-xs text-[#FFFDF9]/75">{item.meta}</div>
              </button>
            ))}
          </div>
        </div>

        <div
          className="ad-3d-stage flex justify-center"
          onPointerMove={handlePointerMove}
          onPointerLeave={() => setTilt({ rx: 0, ry: 0, mx: 50, my: 35 })}
        >
          <div
            ref={frameRef}
            className="ad-3d-frame relative w-full max-w-[430px] rounded-xl border border-[#E2C078]/40 bg-gradient-to-br from-[#E2C078]/25 to-[#C89B3C]/5 p-3.5 shadow-2xl"
            style={{
              transform: `rotateX(${tilt.rx.toFixed(2)}deg) rotateY(${tilt.ry.toFixed(2)}deg) translateZ(8px)`,
            }}
          >
            <img
              src={CAMPAIGN_IMAGES.ad3dModel}
              alt="Indian jewellery model wearing royal gold necklace, jhumkas, maang tikka, bangles, and ring"
              className="aspect-[3/4] w-full rounded-lg object-cover"
              referrerPolicy="no-referrer"
            />
            <div
              className="pointer-events-none absolute inset-3.5 rounded-lg mix-blend-screen"
              style={{
                background: `radial-gradient(circle at ${tilt.mx.toFixed(1)}% ${tilt.my.toFixed(1)}%, rgba(255, 236, 185, 0.24), transparent 58%)`,
              }}
            />
          </div>
        </div>
      </div>
    </section>
  );
};
