<script setup>
import { motion } from 'motion-v'
import { computed } from 'vue'

const props = defineProps({
  deplaçable: { type: Boolean, default: true },
  interactif: { type: Boolean, default: false },
  padding: { type: String, default: 'p-6' },
})

const classes = computed(() => [
  'relative overflow-hidden rounded-3xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm transition-colors',
  props.deplaçable ? 'hover:shadow-xl hover:shadow-slate-900/5 dark:hover:shadow-black/40' : '',
  props.interactif ? 'cursor-pointer hover:border-emerald-400/50 dark:hover:border-emerald-500/40' : '',
  props.padding,
])
</script>

<template>
  <motion.div
    v-if="deplaçable"
    :initial="{ opacity: 0, y: 24, scale: 0.98 }"
    :animate="{ opacity: 1, y: 0, scale: 1, transition: { type: 'spring', stiffness: 120, damping: 18 } }"
    :while-hover="interactif ? { y: -4 } : undefined"
    :while-tap="interactif ? { scale: 0.99 } : undefined"
    class="overflow-hidden rounded-3xl"
  >
    <div :class="classes">
      <slot />
    </div>
  </motion.div>
  <div v-else :class="classes">
    <slot />
  </div>
</template>