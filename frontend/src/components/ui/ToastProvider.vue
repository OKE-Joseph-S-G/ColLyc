<script setup>
import { AnimatePresence, motion } from 'motion-v'
import { toastsState, retirer } from '../../stores/toasts.js'
import { CheckCircle2, AlertCircle, Info, X } from '@lucide/vue'

const styleParType = {
  succes: {
    icone: CheckCircle2,
    classes: 'border-emerald-300/40 dark:border-emerald-500/30 text-emerald-800 dark:text-emerald-200',
    pastille: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
  },
  erreur: {
    icone: AlertCircle,
    classes: 'border-red-300/40 dark:border-red-500/30 text-red-800 dark:text-red-200',
    pastille: 'bg-red-500/15 text-red-600 dark:text-red-400',
  },
  info: {
    icone: Info,
    classes: 'border-blue-300/40 dark:border-blue-500/30 text-blue-800 dark:text-blue-200',
    pastille: 'bg-blue-500/15 text-blue-600 dark:text-blue-400',
  },
}
</script>

<template>
  <div class="fixed top-4 right-4 z-[100] flex flex-col gap-3 w-[min(24rem,92vw)] pointer-events-none">
    <AnimatePresence>
      <motion.div
        v-for="t in toastsState.liste"
        :key="t.id"
        layout
        :initial="{ opacity: 0, x: 60, scale: 0.95 }"
        :animate="{ opacity: 1, x: 0, scale: 1 }"
        :exit="{ opacity: 0, x: 60, scale: 0.9, transition: { duration: 0.2 } }"
        :transition="{ type: 'spring', stiffness: 380, damping: 28 }"
        class="pointer-events-auto rounded-2xl border bg-white/90 dark:bg-slate-900/90 backdrop-blur-xl shadow-xl shadow-slate-900/10 flex items-start gap-3 p-4"
        :class="styleParType[t.type].classes"
      >
        <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0" :class="styleParType[t.type].pastille">
          <component :is="styleParType[t.type].icone" class="w-5 h-5" />
        </div>
        <p class="text-sm font-semibold leading-snug flex-1 pt-1">{{ t.message }}</p>
        <button class="shrink-0 p-1 rounded-lg opacity-50 hover:opacity-100 transition-opacity" @click="retirer(t.id)">
          <X class="w-4 h-4" />
        </button>
      </motion.div>
    </AnimatePresence>
  </div>
</template>