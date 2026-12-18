import React from 'react';
import Hero from '../components/Hero.jsx';
import FeatureCards from '../components/FeatureCards.jsx';
import ScrollStory from '../components/ScrollStory.jsx';
import Guide from '../components/Guide.jsx';
import Faq from '../components/Faq.jsx';

export default function HomePage({ onRegister, onTrack }) {
  return (
    <>
      <Hero onRegister={onRegister} onTrack={onTrack} />
      <FeatureCards />
      <ScrollStory />
      <Guide />
      <Faq />
    </>
  );
}
