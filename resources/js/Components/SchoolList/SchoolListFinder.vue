<script setup>
import { ref, computed, watch } from 'vue'
import { router } from '@inertiajs/vue3'

// Choix de l'école puis de la classe, posé sur la page de cahier (.seyes-sheet).
// Chaque champ occupe 3 lignes du cahier : intitulé (32px) + liste déroulante (48px) + 16px.
const props = defineProps({
    directory: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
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
    router.get('/listes-scolaires', { liste: listId.value })
}

const field = 'block h-12 w-full max-w-md rounded-xl border border-slate-400 bg-white px-3 text-base text-slate-900 focus:border-primary-600 focus:outline-none focus:ring-2 focus:ring-primary-600/30 disabled:border-slate-300 disabled:text-slate-400'
</script>

<template>
    <form @submit.prevent="open">
        <label class="mb-4 block">
            <span class="block font-semibold text-slate-800">École</span>
            <select v-model="school" :class="field">
                <option value="" disabled>Choisir l'école</option>
                <option v-for="s in directory" :key="s.school" :value="s.school">{{ s.school }}</option>
            </select>
        </label>
        <label class="mb-4 block">
            <span class="block font-semibold text-slate-800">Classe</span>
            <select v-model="listId" :disabled="!school" :class="field">
                <option value="" disabled>{{ school ? 'Choisir la classe' : "Choisissez d'abord l'école" }}</option>
                <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
        </label>
        <button type="submit" :disabled="!listId"
            class="h-12 w-full max-w-md rounded-full bg-primary-600 px-6 text-base font-semibold text-primary-contrast hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:text-slate-600">
            Afficher la liste
        </button>
    </form>
</template>
