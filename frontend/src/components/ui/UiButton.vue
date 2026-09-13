<script setup>
import { motion } from 'motion-v'
import { Loader2 } from '@lucide/vue'

const props = defineProps({
  type: { type: String, default: 'primaire' }, // primaire | secondaire | fantome | danger | succès plain
  chargement: { type: Boolean, default: false },
  desactive: { type: Boolean, default: false },
  icone: { type: [Object, Function], default: null },
})

const styles = {
  primaire: 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-lg shadow-emerald-600/25 hover:shadow-emerald-500/40',
  secondaire: 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 hover:border-emerald-400 dark:hover:border-emerald-500/50 hover:text-emerald-700 dark:hover:text-emerald-300',
  fantome: 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800',
  danger: 'bg-red-500/10 text-red-600 dark:text-red-400 border border-red-200 dark:border-red-500/30 hover:bg-red-500/20',
}
</script>

<template>
  <motion.button
    :disabled="desactive || chargement"
    :type="type === 'primaire' ? 'button' : undefined"
    :while-hover="{ scale: desactive || chargement ? 1 : 1.02 }"
    :while-tap="{ scale: 0.97 }"
    :transition="{ type: 'spring', stiffness: 500, damping: 25 }"
    class="inline-flex items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-sm font-semibold transition-colors duration-200 disabled:opacity-50 disabled:cursor-not-allowed"
    :class="styles[props.type]"
  >
    <Loader2 v-if="chargement" class="w-4 h-4 animate-spin" />
    <component :is="props.icone" v-else-if="props.icone" class="w-4 h-4" />
    <slot />
  </motion.button>
</template>