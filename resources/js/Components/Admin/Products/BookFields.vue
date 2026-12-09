<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

// `form` : l'objet useForm du formulaire produit (champs author / publisher)
defineProps({
    form: { type: Object, required: true },
})

const bookMode = computed(() => usePage().props.settings?.book_mode === true)
</script>

<template>
    <div v-if="bookMode" class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
        <div>
            <label for="book-author" class="block text-xs font-medium text-gray-700 mb-1">Auteur</label>
            <input id="book-author" v-model="form.author" type="text" maxlength="255"
                placeholder="Ex. Ahmadou Kourouma"
                class="w-full h-9 px-3 text-[13px] border rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                :class="form.errors.author ? 'border-red-300' : 'border-gray-200'">
            <p v-if="form.errors.author" class="mt-1 text-[11px] text-red-500">{{ form.errors.author }}</p>
        </div>
        <div>
            <label for="book-publisher" class="block text-xs font-medium text-gray-700 mb-1">Éditeur</label>
            <input id="book-publisher" v-model="form.publisher" type="text" maxlength="255"
                placeholder="Ex. Éditions du Seuil"
                class="w-full h-9 px-3 text-[13px] border rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                :class="form.errors.publisher ? 'border-red-300' : 'border-gray-200'">
            <p v-if="form.errors.publisher" class="mt-1 text-[11px] text-red-500">{{ form.errors.publisher }}</p>
        </div>
    </div>
</template>
