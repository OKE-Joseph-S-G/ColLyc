<script setup>
import { motion } from 'motion-v'
import { computed } from 'vue'

const props = defineProps({
  valeur: { type: [Number, String], default: 0 },
  libelle: { type: String, required: true },
  icone: { type: [Object, Function], required: true },
  couleur: { type: String, default: 'emerald' },
  suffixe: { type: String, default: '' },
  detail: { type: String, default: '' },
  delai: { type: Number, default: 0 },
})

const palettes = {
  emerald: 'from-emerald-500 to-teal-600 shadow-emerald-600/25',
  bleu: 'from-blue-500 to-indigo-600 shadow-blue-600/25',
  ambre: 'from-amber-500 to-orange-600 shadow-amber-600/25',
  violet: 'from-violet-500 to-purple-600 shadow-violet-600/25',
  rouge: 'from-rose-500 to-red-600 shadow-rose-600/25',
  slate: 'from-slate-600 to-slate-800 shadow-slate-600/25',
}

const affiche = computed(() => {
  const n = Number(props.valeur)
  return Number.isFinite(n) ? n.toLocaleString('fr-FR') : props.valeur
})
</script>

<template>
  <motion.div
    :initial="{ opacity: 0, y: 20, scale: 0.97 }"
    :animate="{ opacity: 1, y: 0, scale: 1, transition: { type: 'spring', stiffness: 120, damping: 16, delay: delai } }"
    :while-hover="{ y: -5 }"
    class="group relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6 shadow-sm hover:shadow-xl hover:shadow-slate-900/5 dark:hover:shadow-black/40 transition-shadow"
  >
    <div class="absolute -top-10 -right-10 w-32 h-32 rounded-full bg-gradient-to-br opacity-10 blur-2xl pointer-events-none transition-transform duration-500 group-hover:scale-150" :class="palettes[couleur]"></div>
    <div class="flex items-start justify-between gap-3">
      <div>
        <p class="text-xs font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">{{ libelle }}</p>
        <p class="mt-2 text-3xl sm:text-[2rem] font-black tracking-tight text-slate-900 dark:text-white tabular-nums">{{ affiche }}<span v-if="suffixe" class="text-xl font-bold text-slate-400">{{ suffixe }}</span></p>
        <p v-if="detail" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ detail }}</p>
      </div>
      <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-2xl bg-gradient-to-br text-white flex items-center justify-center shadow-lg shrink-0 transition-transform group-hover:scale-110 group-hover:-rotate-6" :class="palettes[couleur]">
        <component :is="icone" class="w-5 h-5 sm:w-6 sm:h-6" />
      </div>
    </div>
  </motion.div>
</template>