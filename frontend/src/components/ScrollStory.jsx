import { useEffect, useRef, useState } from 'react';
import { STEPS } from '../data/content.js';
import '../styles/scroll-story.css';

export default function ScrollStory() {
  const [activeIndex, setActiveIndex] = useState(0);
  const stepRefs = useRef([]);
  const activeStep = STEPS[activeIndex] || STEPS[0];
  const ActiveIcon = activeStep.icon;

  useEffect(() => {
    if (!('IntersectionObserver' in window)) return undefined;
    const observer = new IntersectionObserver((entries) => {
      const visibleEntries = entries
        .filter((entry) => entry.isIntersecting)
        .sort((first, second) => second.intersectionRatio - first.intersectionRatio);
      if (visibleEntries.length) {
        const nextIndex = Number(visibleEntries[0].target.dataset.storyIndex);
        if (Number.isInteger(nextIndex)) setActiveIndex(nextIndex);
      }
    }, {
      rootMargin: '-34% 0px -38% 0px',
      threshold: [0, .2, .45, .7, 1],
    });

    stepRefs.current.forEach((step) => step && observer.observe(step));
    return () => observer.disconnect();
  }, []);

  return (
    <section id="steps" className="scroll-story" aria-labelledby="scroll-story-heading">
      <div className="container scroll-story-container">
        <header className="scroll-story-heading">
          <span>مسیر پروپوزال</span>
          <h2 id="scroll-story-heading">از ثبت تا تأیید نهایی</h2>
          <p>با پیمایش مراحل، مسیر بررسی پروپوزال را دنبال کنید.</p>
        </header>

        <div className="scroll-story-layout">
          <div className="scroll-story-visual-column">
            <div className="scroll-story-sticky">
              <div className="scroll-story-visual" key={activeIndex}>
                <span className="scroll-story-orbit scroll-story-orbit-outer" aria-hidden="true" />
                <span className="scroll-story-orbit scroll-story-orbit-inner" aria-hidden="true" />
                <span className="scroll-story-large-number" aria-hidden="true">{(activeIndex + 1).toLocaleString('fa-IR')}</span>
                <div className="scroll-story-icon"><ActiveIcon size={40} strokeWidth={1.6} /></div>
                <div className="scroll-story-copy" aria-live="polite">
                  <span>مرحلهٔ {(activeIndex + 1).toLocaleString('fa-IR')} از {STEPS.length.toLocaleString('fa-IR')}</span>
                  <h3>{activeStep.title}</h3>
                  <p>{activeStep.text}</p>
                </div>
                <div className="scroll-story-progress" aria-label={`مرحله ${(activeIndex + 1).toLocaleString('fa-IR')} از ${STEPS.length.toLocaleString('fa-IR')}`}>
                  {STEPS.map((step, index) => <i className={index <= activeIndex ? 'complete' : ''} key={step.title} />)}
                </div>
              </div>
            </div>
          </div>

          <ol className="scroll-story-steps">
            {STEPS.map(({ icon: Icon, title, text }, index) => (
              <li
                className={`scroll-story-step${activeIndex === index ? ' active' : ''}`}
                data-story-index={index}
                key={title}
                ref={(element) => { stepRefs.current[index] = element; }}
                aria-current={activeIndex === index ? 'step' : undefined}
              >
                <span className="scroll-story-step-icon"><Icon size={23} strokeWidth={1.8} /></span>
                <div className="scroll-story-step-copy">
                  <small>مرحلهٔ {(index + 1).toLocaleString('fa-IR')}</small>
                  <h3>{title}</h3>
                  <p>{text}</p>
                </div>
                <span className="scroll-story-step-arrow" aria-hidden="true">←</span>
              </li>
            ))}
          </ol>
        </div>
      </div>
    </section>
  );
}
