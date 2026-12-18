import { useEffect, useRef } from 'react';

const COLORS = [
  { r: 30, g: 190, b: 122 },
  { r: 16, g: 145, b: 99 },
  { r: 224, g: 181, b: 80 },
  { r: 244, g: 203, b: 112 },
];

export default function AmbientParticles() {
  const canvasRef = useRef(null);

  useEffect(() => {
    const canvas = canvasRef.current;
    const context = canvas?.getContext('2d');
    if (!canvas || !context || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined;

    let width = 0;
    let height = 0;
    let frameId = 0;
    let lastFrame = 0;
    let particles = [];
    const ratio = Math.min(window.devicePixelRatio || 1, 1.5);

    const resize = () => {
      width = window.innerWidth;
      height = window.innerHeight;
      canvas.width = Math.round(width * ratio);
      canvas.height = Math.round(height * ratio);
      canvas.style.width = `${width}px`;
      canvas.style.height = `${height}px`;
      context.setTransform(ratio, 0, 0, ratio, 0, 0);
      const count = Math.min(68, Math.max(24, Math.round((width * height) / 26000)));
      particles = Array.from({ length: count }, (_, index) => {
        const color = COLORS[Math.floor(Math.random() * COLORS.length)];
        return {
          x: Math.random() * width,
          y: Math.random() * height,
          radius: 1 + Math.random() * 1.65,
          alpha: .22 + Math.random() * .38,
          phase: Math.random() * Math.PI * 2,
          driftX: (Math.random() - .5) * .16,
          driftY: -.035 - Math.random() * .12,
          color: index % 3 === 0 ? COLORS[2 + Math.floor(Math.random() * 2)] : color,
        };
      });
    };

    const draw = (time) => {
      if (document.hidden) {
        frameId = 0;
        return;
      }
      const delta = lastFrame ? Math.min((time - lastFrame) / 16.67, 2) : 1;
      lastFrame = time;
      context.clearRect(0, 0, width, height);

      for (const particle of particles) {
        particle.x += particle.driftX * delta;
        particle.y += particle.driftY * delta;
        if (particle.x < -8) particle.x = width + 8;
        if (particle.x > width + 8) particle.x = -8;
        if (particle.y < -10) particle.y = height + 10;

        const pulse = .78 + Math.sin(time * .00055 + particle.phase) * .22;
        const alpha = particle.alpha * pulse;
        const { r, g, b } = particle.color;
        const glowRadius = particle.radius * 7;
        const glow = context.createRadialGradient(particle.x, particle.y, 0, particle.x, particle.y, glowRadius);
        glow.addColorStop(0, `rgba(${r},${g},${b},${alpha * .42})`);
        glow.addColorStop(.28, `rgba(${r},${g},${b},${alpha * .16})`);
        glow.addColorStop(1, `rgba(${r},${g},${b},0)`);
        context.fillStyle = glow;
        context.beginPath();
        context.arc(particle.x, particle.y, glowRadius, 0, Math.PI * 2);
        context.fill();

        context.fillStyle = `rgba(${r},${g},${b},${Math.min(alpha + .14, .72)})`;
        context.beginPath();
        context.arc(particle.x, particle.y, particle.radius, 0, Math.PI * 2);
        context.fill();
      }

      frameId = window.requestAnimationFrame(draw);
    };

    const start = () => {
      if (!document.hidden && !frameId) frameId = window.requestAnimationFrame(draw);
    };
    const stop = () => {
      if (frameId) window.cancelAnimationFrame(frameId);
      frameId = 0;
      lastFrame = 0;
    };

    const handleVisibility = () => (document.hidden ? stop() : start());

    resize();
    start();
    window.addEventListener('resize', resize, { passive: true });
    document.addEventListener('visibilitychange', handleVisibility);

    return () => {
      stop();
      window.removeEventListener('resize', resize);
      document.removeEventListener('visibilitychange', handleVisibility);
    };
  }, []);

  return <canvas ref={canvasRef} className="ambient-particles" aria-hidden="true" />;
}
