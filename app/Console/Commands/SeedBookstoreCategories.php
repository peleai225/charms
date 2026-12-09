<?php

namespace App\Console\Commands;

use App\Models\Category;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Catégories par défaut d'une librairie-papeterie (2 niveaux).
 * Relançable sans risque : une catégorie existante (même slug) est gardée telle quelle.
 */
class SeedBookstoreCategories extends Command
{
    protected $signature = 'librairie:categories';

    protected $description = "Crée les catégories et sous-catégories par défaut d'une librairie";

    /** nom => [icône, [sous-catégories]] */
    private const TREE = [
        'Manuels scolaires' => ['graduation-cap', [
            'Maternelle',
            'Primaire (CP1 - CM2)',
            'Collège (6e - 3e)',
            'Lycée (2nde - Tle)',
            'Annales & examens (CEPE, BEPC, BAC)',
            "Cahiers d'activités & parascolaire",
        ]],
        'Fournitures scolaires' => ['pencil', [
            'Cahiers & protège-cahiers',
            'Stylos, crayons & feutres',
            'Géométrie & calculatrices',
            'Cartables & trousses',
            'Dessin & arts plastiques',
            'Ardoises, craies & accessoires',
        ]],
        'Bureau & entreprise' => ['briefcase', [
            'Papier & ramettes',
            'Classement & archivage',
            'Registres, reçus & factures',
            'Petit matériel de bureau',
            'Encre & toner',
            'Agendas & calendriers',
        ]],
        'Livres' => ['book-open', [
            'Littérature africaine',
            'Romans & classiques',
            'Jeunesse & BD',
            'Religion & spiritualité',
            'Business & développement personnel',
            'Dictionnaires & langues',
            'Vie pratique',
        ]],
        'Informatique & accessoires' => ['laptop', [
            'Ordinateurs & tablettes',
            'Imprimantes & scanners',
            'Souris, claviers & casques',
            'Clés USB & cartes mémoire',
            'Câbles & réseau',
            'Calculatrices scientifiques',
            'Piles, chargeurs & écouteurs',
        ]],
        'Téléphonie' => ['smartphone', [
            'Téléphones',
            'Coques & protections',
            'Chargeurs & batteries externes',
        ]],
        'Vélos, jouets & loisirs' => ['bike', [
            'Vélos & trottinettes',
            'Jouets',
            'Jeux de société & puzzles',
            'Ballons & sport',
        ]],
        'Maison & quotidien' => ['house', [
            'Petit électroménager',
            'Cuisine & vaisselle',
            'Entretien & hygiène',
        ]],
        'Cadeaux & fêtes' => ['gift', [
            'Cartes de vœux & faire-part',
            'Emballage cadeau',
            'Coffrets & idées cadeaux',
        ]],
    ];

    public function handle(): int
    {
        $created = 0;

        DB::transaction(function () use (&$created) {
            $order = 0;
            foreach (self::TREE as $name => [$icon, $children]) {
                $parent = $this->ensure($name, null, ++$order, $icon, $created);
                foreach ($children as $i => $child) {
                    $this->ensure($child, $parent->id, $i + 1, null, $created);
                }
            }
        });

        // Menu de la boutique mis en cache (30 min)
        Cache::forget('nav_categories');
        Cache::forget('home_rayons');

        $this->info("{$created} catégorie(s) créée(s). Les catégories déjà présentes n'ont pas été modifiées.");

        return self::SUCCESS;
    }

    private function ensure(string $name, ?int $parentId, int $order, ?string $icon, int &$created): Category
    {
        $category = Category::firstOrCreate(
            ['slug' => Str::slug($name)],
            ['name' => $name, 'parent_id' => $parentId, 'order' => $order, 'icon' => $icon, 'is_active' => true, 'is_featured' => $parentId === null],
        );

        if ($category->wasRecentlyCreated) {
            $created++;
        }

        return $category;
    }
}
