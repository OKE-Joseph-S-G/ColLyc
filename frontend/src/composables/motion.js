/** Presets de transition et variantes partagés (Framer Motion / motion-v). */
export const spring = { type: 'spring', stiffness: 260, damping: 22, mass: 0.8 }
export const springDouce = { type: 'spring', stiffness: 120, damping: 18 }

export const fadeSlide = (y = 24, delai = 0) => ({
  initial: { opacity: 0, y, filter: 'blur(4px)' },
  enter: { opacity: 1, y: 0, filter: 'blur(0px)', transition: { ...spring, delay: delai } },
  exit: { opacity: 0, y: -18, transition: { duration: 0.25, ease: 'easeIn' } },
})

export const fade = (delai = 0) => ({
  initial: { opacity: 0 },
  enter: { opacity: 1, transition: { duration: 0.45, delay: delai } },
  exit: { opacity: 0, transition: { duration: 0.2 } },
})

/** Variante en cascade pour les listes/cartes. */
export const staggered = {
  parent: { staggerChildren: 0.06, delayChildren: 0.1 },
  item: {
    initial: { opacity: 0, y: 24, scale: 0.97 },
    enter: { opacity: 1, y: 0, scale: 1, transition: spring },
  },
}