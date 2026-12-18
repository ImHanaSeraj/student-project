import React from 'react';
import Hero from '../components/Hero.jsx';
import UniversityMarquee from '../components/UniversityMarquee.jsx';
import FeatureCards from '../components/FeatureCards.jsx';
import Timeline from '../components/Timeline.jsx';
import Guide from '../components/Guide.jsx';
import Faq from '../components/Faq.jsx';

export default function HomePage({ onRegister, onTrack }) {
  return (
    <>
      <Hero onRegister={onRegister} onTrack={onTrack} />
      <UniversityMarquee />
      <FeatureCards />
      <Timeline />
      <Guide />
      <Faq />
    </>
  );
}
