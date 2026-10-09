/**
 * Charte visuelle de l'application mobile ColLyc.
 *
 * Elle reprend les teintes émeraude / ardoise de l'interface web pour que la
 * famille et l'enseignant retrouvent le même produit, quelle que soit la
 * plateforme.
 */

export const Palette = {
  emeraude: '#059669',
  emeraudeFonce: '#047857',
  emeraudeClair: '#D1FAE5',
  ambre: '#D97706',
  rouge: '#DC2626',
  bleu: '#2563EB',
  ardoise: '#0F172A',
  ardoiseMoyenne: '#334155',
  gris: '#64748B',
  bordure: '#E2E8F0',
  fond: '#F8FAFC',
  blanc: '#FFFFFF',
} as const;

export const Espacement = {
  xs: 4,
  sm: 8,
  md: 12,
  lg: 16,
  xl: 24,
  xxl: 32,
} as const;

export const Rayon = {
  sm: 8,
  md: 12,
  lg: 16,
  pilule: 999,
} as const;

export const Typo = {
  titre: 24,
  sousTitre: 18,
  corps: 15,
  petit: 13,
  minuscule: 11,
} as const;
