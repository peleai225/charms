<script setup>
import { ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import SchoolListFinder from '@/Components/SchoolList/SchoolListFinder.vue'
import PhotoListCta from '@/Components/SchoolList/PhotoListCta.vue'
import { Search } from 'lucide-vue-next'
import CategoryIcon from '@/Components/Storefront/CategoryIcon.vue'

// Accueil « grand magasin » (mode librairie) : on y trouve de tout, donc la recherche d'abord,
// puis les rayons en photos réelles, puis la rentrée (liste scolaire sur page de cahier).
defineProps({
    rayons: { type: Array, default: () => [] },
    directory: { type: Array, default: () => [] },
    banner: { type: Object, default: null },
    whatsappNumber: { type: String, default: null },
})

const query = ref('')
function search() {
    const q = query.value.trim()
    if (q) router.get('/boutique', { search: q })
}

const count = (n) => (n > 1 ? `${n} articles` : n === 1 ? '1 article' : 'Bientôt en rayon')
</script>

<template>
    <!-- 1. Recherche : le premier geste dans un magasin qui a de tout -->
    <section class="bg-white">
        <div class="mx-auto max-w-7xl px-4 pt-8 pb-10 md:pt-14 md:pb-14">
            <h1 class="text-[34px] font-extrabold leading-[1.05] tracking-tight text-slate-900 md:text-[56px]">
                Que cherchez-vous ?
            </h1>
            <p class="mt-3 max-w-[56ch] text-lg text-slate-600">
                Fournitures, livres, informatique, téléphonie, jouets, vélos : tout le magasin est en ligne.
            </p>
            <form role="search" @submit.prevent="search" class="mt-6 flex max-w-3xl items-center rounded-full border-2 border-slate-900 bg-white p-1.5 focus-within:border-primary-600">
                <label for="home-search" class="sr-only">Rechercher un article</label>
                <input id="home-search" v-model="query" type="search" enterkeyhint="search" autocomplete="off"
                    placeholder="Un cahier, un roman, une souris, un vélo…"
                    class="h-12 min-w-0 flex-1 rounded-full border-0 bg-transparent px-4 text-base text-slate-900 placeholder:text-slate-400 focus:ring-0">
                <button type="submit" aria-label="Rechercher"
                    class="flex h-12 shrink-0 items-center gap-2 rounded-full bg-primary-600 px-5 font-semibold text-primary-contrast hover:bg-primary-700">
                    <Search class="h-5 w-5" />
                    <span class="hidden sm:inline">Rechercher</span>
                </button>
            </form>
        </div>
    </section>

    <!-- Visuel géré dans l'admin (« Slider principal »), en pleine largeur ; rien d'inventé sinon -->
    <div v-if="banner?.image" class="mx-auto max-w-7xl px-4 pb-10">
        <component :is="banner.link ? 'a' : 'div'" :href="banner.link || undefined" class="block overflow-hidden rounded-3xl">
            <img :src="banner.image" :alt="banner.title || ''" class="aspect-[16/9] w-full object-cover md:aspect-[3/1]" fetchpriority="high" />
        </component>
    </div>

    <!-- 2. Les rayons, en photos réelles -->
    <section v-if="rayons.length" aria-labelledby="rayons-title" class="mx-auto max-w-7xl px-4 pb-14">
        <h2 id="rayons-title" class="text-2xl font-bold text-slate-900 md:text-[28px]">Les rayons</h2>
        <ul class="mt-6 grid grid-cols-2 gap-x-4 gap-y-8 md:gap-x-6 lg:grid-cols-3">
            <li v-for="rayon in rayons" :key="rayon.id" class="min-w-0">
                <Link :href="`/categorie/${rayon.slug}`" class="group block rounded-3xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary-600">
                    <div class="aspect-[4/3] overflow-hidden rounded-3xl bg-slate-100">
                        <img v-if="rayon.image" :src="`/storage/${rayon.image}`" :alt="''" loading="lazy"
                            class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.03] motion-reduce:transition-none" />
                        <!-- Pas encore de photo : l'icône du rayon, en attendant les premiers produits -->
                        <span v-else class="flex h-full items-end p-4 md:p-6"><CategoryIcon :icon="rayon.icon" class="h-12 w-12 text-slate-300 md:h-16 md:w-16" /></span>
                    </div>
                    <p class="mt-3 text-base font-bold text-slate-900 group-hover:text-primary-700 md:text-lg">{{ rayon.name }}</p>
                    <p class="text-sm text-slate-500">{{ count(rayon.products_count) }}</p>
                </Link>
                <ul v-if="rayon.children.length" class="mt-2 hidden space-y-1 sm:block">
                    <li v-for="child in rayon.children" :key="child.id">
                        <Link :href="`/categorie/${child.slug}`" class="text-[15px] text-slate-700 hover:text-primary-700 hover:underline underline-offset-4">{{ child.name }}</Link>
                    </li>
                    <li v-if="rayon.more">
                        <Link :href="`/categorie/${rayon.slug}`" class="text-[15px] font-semibold text-slate-900 hover:text-primary-700 hover:underline underline-offset-4">
                            et {{ rayon.more }} autre{{ rayon.more > 1 ? 's' : '' }}
                        </Link>
                    </li>
                </ul>
            </li>
        </ul>
    </section>

    <!-- 3. Rentrée : la liste de l'école sur une page de cahier -->
    <section aria-labelledby="rentree-title" class="bg-slate-50">
        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 md:py-16 lg:grid-cols-2 lg:gap-16">
            <div class="min-w-0 lg:pt-4">
                <h2 id="rentree-title" class="text-[28px] font-extrabold leading-tight tracking-tight text-slate-900 md:text-[40px]">
                    La liste de l'école, déjà prête.
                </h2>
                <p class="mt-4 max-w-[46ch] text-lg text-slate-600">
                    Choisissez l'école et la classe. Vous retirez ce que l'enfant a déjà, on prépare le reste.
                </p>
                <div class="mt-6 max-w-[52ch]">
                    <PhotoListCta :whatsapp-number="whatsappNumber" />
                </div>
            </div>
            <div class="seyes-sheet min-w-0 rounded-2xl border border-slate-300">
                <SchoolListFinder v-if="directory.length" :directory="directory" />
                <p v-else class="font-semibold text-slate-800">Les listes des écoles seront bientôt en ligne.</p>
            </div>
        </div>
    </section>
</template>
