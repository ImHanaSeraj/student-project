import React from 'react';
import Hero from '../components/Hero.jsx';
import FeatureCards from '../components/FeatureCards.jsx';
import Timeline from '../components/Timeline.jsx';
import Guide from '../components/Guide.jsx';
import Faq from '../components/Faq.jsx';
import FloatingNotices from '../components/FloatingNotices.jsx';

export default function HomePage({ onRegister, onTrack }) {
  return (
    <>
      <Hero onRegister={onRegister} onTrack={onTrack} />
      <FeatureCards />
      <Timeline />
      <Guide />
      <Faq />
      <FloatingNotices />
    </>
  );
}
