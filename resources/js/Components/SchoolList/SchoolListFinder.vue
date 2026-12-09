<script setup>
import { ref, computed, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { Search } from 'lucide-vue-next'

const props = defineProps({
    directory: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    compact: { type: Boolean, default: false },
})

const initial = props.directory.find(s => s.classes.some(c => c.id === props.selectedId))
const school = ref(initial?.school ?? '')
const listId = ref(props.selectedId ?? '')

const classes = computed(() => props.directory.find(s => s.school === school.value)?.classes ?? [])

watch(school, () => {
    listId.value = classes.value.length === 1 ? classes.value[0].id : ''
})

function open() {
    if (!listId.value) return
    router.get('/listes-scolaires', { liste: listId.value }, { preserveScroll: !props.compact })
}
</script>

<template>
    <form @submit.prevent="open" class="grid gap-3" :class="compact ? 'sm:grid-cols-[1fr_1fr_auto]' : 'md:grid-cols-[1fr_1fr_auto]'">
        <label class="block">
            <span class="mb-1 block text-sm font-medium text-slate-700">École</span>
            <select v-model="school" class="h-12 w-full rounded-lg border border-slate-300 bg-white px-3 text-base text-slate-900 focus:border-primary-600 focus:outline-none focus:ring-2 focus:ring-primary-600/20">
                <option value="" disabled>Choisir l'école</option>
                <option v-for="s in directory" :key="s.school" :value="s.school">{{ s.school }}</option>
            </select>
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium text-slate-700">Classe</span>
            <select v-model="listId" :disabled="!school" class="h-12 w-full rounded-lg border border-slate-300 bg-white px-3 text-base text-slate-900 focus:border-primary-600 focus:outline-none focus:ring-2 focus:ring-primary-600/20 disabled:bg-slate-100 disabled:text-slate-400">
                <option value="" disabled>{{ school ? 'Choisir la classe' : "D'abord l'école" }}</option>
                <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
        </label>
        <button type="submit" :disabled="!listId"
            class="inline-flex h-12 items-center justify-center gap-2 self-end rounded-lg bg-primary-600 px-6 text-base font-semibold text-primary-contrast transition-colors hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50">
            <Search class="h-5 w-5" />
            Voir la liste
        </button>
    </form>
</template>
