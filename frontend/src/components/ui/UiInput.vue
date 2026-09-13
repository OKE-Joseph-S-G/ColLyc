<script setup>
import { computed } from 'vue'

const props = defineProps({
  modele: { type: String, default: 'label-flottant' },
})

const classes = computed(() => {
  const base = 'peer w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/60 py-2.5 px-4 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 transition-all duration-200'
  if (props.modele === 'label-flottant') return base + ' pl-11'
  return base
})
</script>

<template>
  <div class="relative">
    <component :is="$attrs.icone" v-if="$attrs.icone" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
    <input
      v-bind="$attrs"
      :class="classes"
      class="focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus:bg-white dark:focus:bg-slate-800"
    />
    <label
      v-if="modele === 'label-flottant'"
      class="pointer-events-none absolute left-11 top-2.5 text-xs text-slate-400 transition-all"
    >
      <slot />
    </label>
  </div>
</template>