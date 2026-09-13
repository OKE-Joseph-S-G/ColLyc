<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\Sexe;
use App\Models\Classe;
use App\Models\ClasseMatiere;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\Matiere;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Données de démonstration : crée 10 enseignants (comptes + fiches) et les
 * affecte chacun à une seule matière d'une seule classe (professeur principal
 * dans la foulée). Idempotent : utilisateurs et fiches mis à jour via
 * updateOrCreate, ré-affectations sans doublon.
 */
class DemoEnseignantsSeeder extends Seeder
{
    /** @var list<array{nom: string, prenoms: string}> */
    private array $profils = [
        ['nom' => 'AGOSSA', 'prenoms' => 'Koffi'],
        ['nom' => 'HOUNSOU', 'prenoms' => 'Edwige'],
        ['nom' => 'GBAGUIDI', 'prenoms' => 'Serges'],
        ['nom' => 'DOSSOU', 'prenoms' => 'Reine'],
        ['nom' => 'TCHIBOZO', 'prenoms' => 'Fidèle'],
        ['nom' => 'AKPAKI', 'prenoms' => 'Lucrèce'],
        ['nom' => 'KOUDJRA', 'prenoms' => 'Judicaël'],
        ['nom' => 'SODABI', 'prenoms' => 'Grâce'],
        ['nom' => 'MENSAH', 'prenoms' => 'Boris'],
        ['nom' => 'ADJOVI', 'prenoms' => 'Mireille'],
    ];

    public function run(): void
    {
        $etablissement = Etablissement::query()->first();

        if ($etablissement === null) {
            $this->command?->error("Aucun établissement trouvé. Lancez d'abord EtablissementSeeder.");

            return;
        }

        $classes = Classe::query()->orderBy('id')->get();
        $matieres = Matiere::query()->where('est_conduite', false)->orderBy('id')->get();

        $effectues = [];

        foreach ($this->profils as $index => $profil) {
            $classe = $classes->get($index);
            $matiere = $matieres->get($index);

            if ($classe === null || $matiere === null) {
                continue;
            }

            $classeMatiere = ClasseMatiere::query()
                ->where('classe_id', $classe->id)
                ->where('matiere_id', $matiere->id)
                ->first();

            if ($classeMatiere === null) {
                continue;
            }

            $numero = $index + 2;
            $email = Enseignant::proposerEmail($profil['nom'], $profil['prenoms']);
            $matricule = 'ENS-'.str_pad((string) (1000 + $index), 5, '0', STR_PAD_LEFT);

            $enseignant = $this->assurerEnseignant($etablissement, $profil, $email, $matricule, $numero);

            $classeMatiere->update(['enseignant_id' => $enseignant->id]);
            $classe->update(['professeur_principal_id' => $enseignant->id]);

            $effectues[] = sprintf(
                '%s (%s) → %s en %s',
                trim("{$profil['nom']} {$profil['prenoms']}"),
                $email,
                $matiere->nom,
                $classe->nom,
            );
        }

        // Fiche + affectation pour le compte enseignant Emile TCHABI (emile.tchabi@gmail.com)
        $this->assurerCompteTchabi($etablissement, $classes, $matieres, $effectues);

        $this->command?->table(
            ['Enseignant', 'Affectation'],
            collect($effectues)->map(fn (string $ligne): array => [$ligne, 'OK'])->toArray(),
        );

        $this->command?->info(count($effectues).' enseignants créés/affectés.');
    }

    /** @param  array{nom: string, prenoms: string}  $profil */
    private function assurerEnseignant(
        Etablissement $etablissement,
        array $profil,
        string $email,
        string $matricule,
        int $numero,
    ): Enseignant {
        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Professeur '.trim("{$profil['nom']} {$profil['prenoms']}"),
                'password' => 'password',
                'role' => Role::Enseignant,
                'telephone' => '+229'.str_pad((string) (91000000 + $numero), 8, '0', STR_PAD_LEFT),
                'etablissement_id' => $etablissement->id,
                'doit_changer_mot_de_passe' => false,
            ],
        );

        return Enseignant::updateOrCreate(
            ['email' => $email],
            [
                'user_id' => $user->id,
                'matricule' => $matricule,
                'nom' => $profil['nom'],
                'prenoms' => $profil['prenoms'],
                'sexe' => Sexe::Masculin,
                'date_naissance' => now()->subYears(35)->toDateString(),
                'telephone' => $user->telephone,
                'email' => $email,
                'diplome' => 'Licence',
                'etablissement_id' => $etablissement->id,
            ],
        );
    }

    /** @param  list<string>  $effectues */
    private function assurerCompteTchabi(
        Etablissement $etablissement,
        Collection $classes,
        Collection $matieres,
        array &$effectues,
    ): void {
        $user = User::query()->where('email', Enseignant::proposerEmail('TCHABI', 'Emile'))->first();

        if ($user === null) {
            return;
        }

        $enseignant = Enseignant::query()->updateOrCreate(
            ['email' => $user->email],
            [
                'user_id' => $user->id,
                'matricule' => 'ENS-00001',
                'nom' => 'TCHABI',
                'prenoms' => 'Emile',
                'sexe' => Sexe::Masculin,
                'telephone' => $user->telephone,
                'email' => $user->email,
                'diplome' => 'Master',
                'etablissement_id' => $etablissement->id,
            ],
        );

        $classe = $classes->get(10);
        $matiere = $matieres->first(function (Matiere $matiere): bool {
            return $matiere->code === 'MATHS';
        }) ?? $matieres->first();

        if ($classe === null || $matiere === null) {
            return;
        }

        $classeMatiere = ClasseMatiere::query()
            ->where('classe_id', $classe->id)
            ->where('matiere_id', $matiere->id)
            ->first();

        if ($classeMatiere !== null) {
            $classeMatiere->update(['enseignant_id' => $enseignant->id]);
            $classe->update(['professeur_principal_id' => $enseignant->id]);

            $effectues[] = sprintf(
                'TCHABI Emile ('.Enseignant::proposerEmail('TCHABI', 'Emile').') → %s en %s',
                $matiere->nom,
                $classe->nom,
            );
        }
    }
}
