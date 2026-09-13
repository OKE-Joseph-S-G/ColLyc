import { ref, reactive, watch, onMounted, onUnmounted } from 'vue'

/** Anime un nombre de 0 (ou une valeur initiale) vers `cible` avec easing. */
export function useAnimatedNumber (cible, { duree = 1200, initial = 0, decimales = 0 } = {}) {
  const affiche = ref(initial)
  const afficheDec = ref(initial.toFixed(decimales))
  let raf = 0

  function animer (nouvelleCible) {
    if (raf) cancelAnimationFrame(raf)
    const debut = performance.now()
    const from = Number(affiche.value)

    const tick = (maintenant) => {
      const p = Math.min(1, (maintenant - debut) / duree)
      const ease = 1 - Math.pow(1 - p, 3)
      const valeur = from + (nouvelleCible - from) * ease
      affiche.value = valeur
      afficheDec.value = valeur.toFixed(decimales)
      if (p < 1) raf = requestAnimationFrame(tick)
    }
    raf = requestAnimationFrame(tick)
  }

  watch(cible, (val) => animer(Number(val ?? 0)))

  onMounted(() => animer(Number(cible.value ?? 0)))
  onUnmounted(() => cancelAnimationFrame(raf))

  return reactive({ affiche, afficheDec })
}