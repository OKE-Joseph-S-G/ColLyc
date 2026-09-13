<script setup>
const props = defineProps({
  couleur: { type: String, default: 'emerald' },
  doux: { type: Boolean, default: true },
  icone: { type: [Object, Function], default: null },
})

const styles = {
  emerald: 'bg-emerald-100/80 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-200/70 dark:border-emerald-500/20',
  bleu: 'bg-blue-100/80 dark:bg-blue-500/15 text-blue-700 dark:text-blue-300 border-blue-200/70 dark:border-blue-500/20',
  ambre: 'bg-amber-100/80 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200/70 dark:border-amber-500/20',
  rouge: 'bg-red-100/80 dark:bg-red-500/15 text-red-700 dark:text-red-300 border-red-200/70 dark:border-red-500/20',
  violet: 'bg-violet-100/80 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300 border-violet-200/70 dark:border-violet-500/20',
  slate: 'bg-slate-100/80 dark:bg-slate-800/80 text-slate-600 dark:text-slate-300 border-slate-200/70 dark:border-slate-700',
  rose: 'bg-pink-100/80 dark:bg-pink-500/15 text-pink-700 dark:text-pink-300 border-pink-200/70 dark:border-pink-500/20',
}
</script>

<template>
  <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-bold" :class="styles[props.couleur]">
    <component :is="props.icone" v-if="props.icone" class="w-3.5 h-3.5" />
    <slot />
  </span>
</template>