<script setup>
import { AnimatePresence, motion } from 'motion-v'
import { X } from '@lucide/vue'

const props = defineProps({
  ouvert: { type: Boolean, default: false },
  titre: { type: String, default: '' },
  sous_titre: { type: String, default: '' },
  large: { type: Boolean, default: false },
})

const emit = defineEmits(['fermer'])
</script>

<template>
  <Teleport to="body">
    <AnimatePresence>
      <div v-if="ouvert" class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center p-0 sm:p-6" @click.self="emit('fermer')">
      <motion.div
        class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm"
        :initial="{ opacity: 0 }"
        :animate="{ opacity: 1 }"
        :exit="{ opacity: 0, transition: { duration: 0.2 } }"
      />
      <motion.div
        :initial="{ opacity: 0, y: 60, scale: 0.96 }"
        :animate="{ opacity: 1, y: 0, scale: 1 }"
        :exit="{ opacity: 0, y: 40, scale: 0.97, transition: { duration: 0.22, ease: 'easeIn' } }"
        :transition="{ type: 'spring', stiffness: 300, damping: 28 }"
        class="relative w-full sm:rounded-3xl rounded-t-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 shadow-2xl flex flex-col max-h-[92vh]"
        :class="large ? 'max-w-3xl' : 'max-w-xl'"
      >
        <div v-if="titre" class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
          <div>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ titre }}</h3>
            <p v-if="sous_titre" class="text-xs text-slate-400 dark:text-slate-500 mt-0.5 font-medium">{{ sous_titre }}</p>
          </div>
          <button class="p-2 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 transition-colors" @click="emit('fermer')">
            <X class="w-5 h-5" />
          </button>
        </div>
        <div class="px-6 py-5 overflow-y-auto flex-1">
          <slot />
        </div>
        <div v-if="$slots.pied" class="px-6 py-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 rounded-b-3xl flex justify-end gap-3">
          <slot name="pied" />
        </div>
      </motion.div>
    </div>
    </AnimatePresence>
  </Teleport>
</template>