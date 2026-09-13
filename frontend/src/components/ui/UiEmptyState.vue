<script setup>
defineProps({
  icone: { type: [Object, Function], default: null },
  titre: { type: String, default: 'Aucune donnée' },
  sous_titre: { type: String, default: '' },
})
</script>

<template>
  <div class="rounded-3xl border border-dashed border-slate-200 dark:border-slate-800 bg-white/50 dark:bg-slate-900/50 p-14 text-center">
    <div v-if="icone" class="w-16 h-16 rounded-3xl bg-gradient-to-br from-slate-100 to-slate-200 dark:from-slate-800 dark:to-slate-800/50 flex items-center justify-center mx-auto mb-4">
      <component :is="icone" class="w-8 h-8 text-slate-400 dark:text-slate-600" />
    </div>
    <p class="font-bold text-slate-700 dark:text-slate-300">{{ titre }}</p>
    <p v-if="sous_titre" class="text-sm text-slate-400 dark:text-slate-500 mt-1">{{ sous_titre }}</p>
    <div v-if="$slots.actions" class="mt-6">
      <slot name="actions" />
    </div>
  </div>
</template>