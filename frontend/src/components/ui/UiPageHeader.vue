<template>
  <div class="rounded-2xl border border-slate-200/70 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-sm">
    <div class="p-4 sm:p-6 border-b border-slate-100 dark:border-slate-800 flex items-end justify-between gap-4">
      <div class="flex items-start gap-4">
        <div v-if="$slots.icone" class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shadow-lg shadow-emerald-600/25 shrink-0">
          <slot name="icone" />
        </div>
        <div>
          <h1 class="text-2xl sm:text-[1.7rem] font-extrabold tracking-tight text-slate-900 dark:text-white">{{ titre }}</h1>
          <p v-if="sous_titre" class="text-slate-500 dark:text-slate-400 mt-1 text-sm">{{ sous_titre }}</p>
        </div>
      </div>
      <div class="shrink-0">
        <slot name="actions" />
      </div>
    </div>
  </div>
</template>

<script setup>
defineProps({
  titre: { type: String, required: true },
  sous_titre: { type: String, default: '' },
})
</script>