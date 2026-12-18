import { useEffect, useMemo, useRef, useState } from 'react';
import { Atom, BrainCircuit, Cpu, Dna, Leaf, Network, Radio, Shield, Sparkles } from 'lucide-react';
import '../styles/research-globe.css';

const AREAS = [
  { id: 'ai', label: 'هوش مصنوعی', detail: 'مدل‌های هوشمند، یادگیری ماشین و پردازش زبان طبیعی', icon: BrainCircuit, lat: 33, lon: -23, color: '#79e6ad' },
  { id: 'data', label: 'علوم داده', detail: 'تحلیل داده‌های پژوهشی و استخراج بینش‌های کاربردی', icon: Network, lat: 4, lon: 19, color: '#86d9ff' },
  { id: 'software', label: 'مهندسی نرم‌افزار', detail: 'طراحی سامانه‌های پایدار، مقیاس‌پذیر و انسان‌محور', icon: Cpu, lat: -27, lon: 38, color: '#ffc978' },
  { id: 'security', label: 'امنیت سایبری', detail: 'حفاظت از داده‌ها، حریم خصوصی و زیرساخت‌های دیجیتال', icon: Shield, lat: 39, lon: 47, color: '#f49bb1' },
  { id: 'energy', label: 'انرژی پایدار', detail: 'راهکارهای پژوهشی برای بهره‌وری و انرژی پاک', icon: Leaf, lat: -38, lon: -29, color: '#a6e67d' },
  { id: 'robotics', label: 'رباتیک', detail: 'سامانه‌های خودکار و تعامل هوشمند انسان و ماشین', icon: Radio, lat: -8, lon: -54, color: '#d0a6ff' },
  { id: 'biotech', label: 'زیست‌فناوری', detail: 'همکاری میان علوم زیستی، فناوری و سلامت', icon: Dna, lat: 15, lon: 69, color: '#ffb17e' },
  { id: 'education', label: 'فناوری آموزشی', detail: 'ابزارهای دیجیتال برای یادگیری و آموزش اثربخش', icon: Sparkles, lat: 54, lon: 5, color: '#ffd96e' },
];

const CONNECTIONS = [[0, 1], [0, 2], [0, 3], [0, 7], [1, 2], [1, 4], [1, 6], [2, 3], [2, 5], [3, 6], [4, 5], [4, 7], [5, 7], [6, 7]];
const CENTER = 250;
const RADIUS = 183;
const SURFACE_DOTS = Array.from({ length: 144 }, (_, index) => {
  const y = 1 - ((index + .5) / 144) * 2;
  const latitude = Math.asin(y) * 180 / Math.PI;
  const longitude = ((index * 137.507764) % 360) - 180;
  return { id: index, latitude, longitude, size: index % 9 === 0 ? 2.5 : 1.45 + (index % 3) * .25 };
});
const SURFACE_LINKS = (() => {
  const links = new Set();
  SURFACE_DOTS.forEach((point, index) => {
    const nearest = SURFACE_DOTS
      .map((other, otherIndex) => {
        if (otherIndex === index) return null;
        const a = project(point.latitude, point.longitude, 0);
        const b = project(other.latitude, other.longitude, 0);
        return { otherIndex, distance: (a.x - b.x) ** 2 + (a.y - b.y) ** 2 + (a.depth - b.depth) ** 2 };
      })
      .filter(Boolean)
      .sort((first, second) => first.distance - second.distance)
      .slice(0, 3);
    nearest.forEach(({ otherIndex }) => links.add(`${Math.min(index, otherIndex)}-${Math.max(index, otherIndex)}`));
  });
  return [...links].map((link) => link.split('-').map(Number));
})();

function project(lat, lon, angle) {
  const latitude = lat * Math.PI / 180;
  const longitude = (lon + angle) * Math.PI / 180;
  const x = Math.cos(latitude) * Math.sin(longitude);
  const y = Math.sin(latitude);
  const z = Math.cos(latitude) * Math.cos(longitude);
  const tilt = -14 * Math.PI / 180;
  const tiltedY = y * Math.cos(tilt) - z * Math.sin(tilt);
  const depth = y * Math.sin(tilt) + z * Math.cos(tilt);
  return { x: CENTER + x * RADIUS, y: CENTER - tiltedY * RADIUS, depth };
}

function makeGridLine(type, fixed, angle) {
  const commands = [];
  let drawing = false;
  for (let step = -88; step <= 88; step += 3) {
    const point = type === 'latitude' ? project(fixed, step, angle) : project(step, fixed, angle);
    if (point.depth > 0.015) {
      commands.push(`${drawing ? 'L' : 'M'}${point.x.toFixed(1)},${point.y.toFixed(1)}`);
      drawing = true;
    } else {
      drawing = false;
    }
  }
  return commands.join(' ');
}

export default function ResearchGlobe() {
  const [angle, setAngle] = useState(-18);
  const [selectedId, setSelectedId] = useState('ai');
  const dragging = useRef(false);
  const lastX = useRef(0);
  const lastInteraction = useRef(0);
  const selected = AREAS.find((area) => area.id === selectedId) || AREAS[0];
  const SelectedIcon = selected.icon;

  useEffect(() => {
    let frame = 0;
    let previous = 0;
    let elapsedSinceRender = 0;
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const animate = (now) => {
      if (previous) elapsedSinceRender += now - previous;
      previous = now;
      if (!reduceMotion && !dragging.current && now - lastInteraction.current > 2200 && elapsedSinceRender > 40) {
        setAngle((value) => value + elapsedSinceRender * 0.003);
        elapsedSinceRender = 0;
      }
      frame = window.requestAnimationFrame(animate);
    };
    frame = window.requestAnimationFrame(animate);
    return () => window.cancelAnimationFrame(frame);
  }, []);

  const gridPaths = useMemo(() => [
    ...[-60, -30, 0, 30, 60].map((latitude) => makeGridLine('latitude', latitude, angle)),
    ...[-60, -30, 0, 30, 60].map((longitude) => makeGridLine('longitude', longitude, angle)),
  ], [angle]);
  const projectedAreas = useMemo(() => AREAS.map((area) => ({ ...area, point: project(area.lat, area.lon, angle) })), [angle]);
  const projectedSurface = useMemo(() => SURFACE_DOTS.map((dot) => ({ ...dot, point: project(dot.latitude, dot.longitude, angle) })), [angle]);
  const surfacePaths = useMemo(() => SURFACE_LINKS.map(([from, to]) => {
    const first = projectedSurface[from].point;
    const second = projectedSurface[to].point;
    if (first.depth <= .015 || second.depth <= .015) return null;
    return { d: `M${first.x.toFixed(1)},${first.y.toFixed(1)} L${second.x.toFixed(1)},${second.y.toFixed(1)}`, key: `${from}-${to}` };
  }).filter(Boolean), [projectedSurface]);
  const paths = useMemo(() => CONNECTIONS.map(([from, to]) => {
    const first = projectedAreas[from].point;
    const second = projectedAreas[to].point;
    if (first.depth <= 0 || second.depth <= 0) return null;
    return { d: `M${first.x.toFixed(1)},${first.y.toFixed(1)} L${second.x.toFixed(1)},${second.y.toFixed(1)}`, key: `${from}-${to}` };
  }).filter(Boolean), [projectedAreas]);

  const handlePointerDown = (event) => {
    dragging.current = true;
    lastX.current = event.clientX;
    lastInteraction.current = performance.now();
    event.currentTarget.setPointerCapture?.(event.pointerId);
  };
  const handlePointerMove = (event) => {
    if (!dragging.current) return;
    const delta = event.clientX - lastX.current;
    lastX.current = event.clientX;
    setAngle((value) => value + delta * .42);
    lastInteraction.current = performance.now();
  };
  const handlePointerUp = () => { dragging.current = false; lastInteraction.current = performance.now(); };
  const handleKeyDown = (event) => {
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
      event.preventDefault();
      setAngle((value) => value + (event.key === 'ArrowLeft' ? 12 : -12));
      lastInteraction.current = performance.now();
    }
  };

  return (
    <section className="research-globe-section" aria-labelledby="research-globe-title">
      <div className="research-globe-container">
        <header className="research-globe-heading">
          <span className="research-globe-eyebrow"><Atom size={16} /> شبکهٔ پژوهش</span>
          <h2 id="research-globe-title">ایده‌ها، در مدار همکاری</h2>
          <p>حوزه‌های تحقیقاتی به هم پیوند می‌خورند تا مسیرهای تازه‌ای برای پژوهش شکل بگیرد.</p>
        </header>
        <div className="research-globe-layout">
          <div className="research-globe-stage">
            <div className="research-globe-halo" aria-hidden="true" />
            <svg
              className="research-globe-svg"
              viewBox="0 0 500 500"
              role="group"
              aria-label={`کرهٔ پژوهشی تعاملی؛ برای دیدن حوزه‌ها کره را بچرخانید و نام هر حوزه را انتخاب کنید. حوزهٔ انتخاب‌شده: ${selected.label}.`}
              onPointerDown={handlePointerDown}
              onPointerMove={handlePointerMove}
              onPointerUp={handlePointerUp}
              onPointerCancel={handlePointerUp}
              onKeyDown={handleKeyDown}
              tabIndex={0}
            >
              <defs>
                <radialGradient id="research-globe-fill" cx="35%" cy="30%">
                  <stop offset="0%" stopColor="#247d5d" stopOpacity=".48" />
                  <stop offset="72%" stopColor="#0a4437" stopOpacity=".91" />
                  <stop offset="100%" stopColor="#062c26" stopOpacity=".98" />
                </radialGradient>
                <radialGradient id="research-globe-shine" cx="27%" cy="22%">
                  <stop offset="0%" stopColor="#ffffff" stopOpacity=".2" />
                  <stop offset="100%" stopColor="#ffffff" stopOpacity="0" />
                </radialGradient>
                <clipPath id="research-globe-clip"><circle cx={CENTER} cy={CENTER} r={RADIUS} /></clipPath>
                <filter id="research-globe-glow" x="-150%" y="-150%" width="400%" height="400%"><feGaussianBlur stdDeviation="5" result="blur" /><feMerge><feMergeNode in="blur" /><feMergeNode in="SourceGraphic" /></feMerge></filter>
              </defs>
              <circle className="research-globe-shadow" cx={CENTER} cy={CENTER + 9} r={RADIUS + 4} />
              <circle cx={CENTER} cy={CENTER} r={RADIUS} fill="url(#research-globe-fill)" />
              <circle cx={CENTER} cy={CENTER} r={RADIUS} fill="url(#research-globe-shine)" />
              <g clipPath="url(#research-globe-clip)" className="research-globe-grid">
                {gridPaths.map((d, index) => <path key={`grid-${index}`} d={d} />)}
                {surfacePaths.map(({ d, key }) => <path className="research-globe-surface-link" key={`surface-${key}`} d={d} />)}
                {projectedSurface.map(({ id, point, size }) => (
                  <circle
                    className={`research-globe-surface-dot${point.depth < 0 ? ' far' : ''}${id % 9 === 0 ? ' bright' : ''}`}
                    key={`surface-dot-${id}`}
                    cx={point.x}
                    cy={point.y}
                    r={size}
                  />
                ))}
                {paths.map(({ d, key }) => <path className="research-globe-connection" key={key} d={d} />)}
              </g>
              <circle className="research-globe-rim" cx={CENTER} cy={CENTER} r={RADIUS} />
              {projectedAreas.map(({ id, label, detail, color, point }) => {
                const visible = point.depth > .04;
                const selectedNode = selectedId === id;
                const nodeRadius = selectedNode ? 7.5 : 5;
                const labelWidth = label.length * 6.3 + 20;
                const chooseArea = () => {
                  setSelectedId(id);
                  lastInteraction.current = performance.now();
                };
                return (
                  <g
                    key={id}
                    className={`research-globe-node${selectedNode ? ' selected' : ''}${visible ? '' : ' far-side'}`}
                    style={{ '--node-color': color }}
                    role="button"
                    tabIndex={visible ? 0 : -1}
                    aria-label={`${label}: ${detail}`}
                    aria-pressed={selectedNode}
                    onClick={chooseArea}
                    onKeyDown={(event) => {
                      if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        event.stopPropagation();
                        chooseArea();
                      }
                    }}
                  >
                    <title>{label} — {detail}</title>
                    {selectedNode && visible && <circle className="research-globe-node-halo" cx={point.x} cy={point.y} r="16" fill={color} opacity=".16" />}
                    <circle className="research-globe-node-point" cx={point.x} cy={point.y} r={nodeRadius} fill={color} filter={visible ? 'url(#research-globe-glow)' : undefined} />
                    {visible && <g className="research-globe-label" transform={`translate(${point.x},${point.y - 17})`}>
                      <rect x={-labelWidth / 2} y={-9} width={labelWidth} height="19" rx="9.5" />
                      <text textAnchor="middle" y="4">{label}</text>
                    </g>}
                  </g>
                );
              })}
              <g className="research-globe-center-mark" aria-hidden="true"><circle cx={CENTER} cy={CENTER} r="17" /><path d={`M${CENTER - 7} ${CENTER}h14M${CENTER} ${CENTER - 7}v14`} /></g>
            </svg>
            <div className="research-globe-orbit orbit-one" aria-hidden="true" />
            <div className="research-globe-orbit orbit-two" aria-hidden="true" />
            <p className="research-globe-hint">برای چرخاندن، بکشید <span aria-hidden="true">·</span> جهت‌نما</p>
          </div>

          <div className="research-globe-details">
            <span className="research-globe-detail-kicker">حوزهٔ انتخاب‌شده</span>
            <div className="research-globe-selected">
              <span className="research-globe-selected-icon" style={{ '--area-color': selected.color }}><SelectedIcon size={26} /></span>
              <div><h3>{selected.label}</h3><p>{selected.detail}</p></div>
            </div>
            <div className="research-globe-network-note"><span><Sparkles size={16} /></span><p>کره را بکشید یا از کلیدهای جهت‌نما استفاده کنید؛ نام‌های روی سطح را انتخاب کنید تا توضیحات هر حوزه را ببینید.</p></div>
          </div>
        </div>
      </div>
    </section>
  );
}
