<?php

namespace App\Services;

use App\Enums\Cycle;
use App\Enums\Decision;
use App\Enums\StatutInscription;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Inscription;
use App\Models\Niveau;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PassageClasseService
{
    public const SEUIL_PASSAGE = 10.0;

    /**
     * Promeut en classe supérieure les élèves ayant une moyenne annuelle >= 10
     * à l'issue de l'année scolaire. La promotion crée une inscription active
     * dans la classe cible de l'année suivante (même établissement, niveau
     * suivant, même série pour le second cycle).
     *
     * @return array{
     *     promus: int,
     *     non_promus: int,
     *     redoublants: int,
     *     reorientes: int,
     *     sans_moyenne: int,
     *     non_affectes: int,
     *     deja_inscrits: int,
     *     promus_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float, classe_cible: string}>,
     *     non_promus_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float}>,
     *     redoublants_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float}>,
     *     reorientes_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float}>,
     * }
     */
    public function promouvoir(AnneeScolaire $anneeCourante, AnneeScolaire $anneeCible): array
    {
        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $anneeCourante->getKey())
            ->where('statut', StatutInscription::Actif->value)
            ->with(['eleve:id,matricule,nom,prenoms,sexe', 'classe:id,nom,niveau_id,serie_id,etablissement_id,annee_scolaire_id', 'classe.niveau:id,cycle,ordre'])
            ->get();

        if ($inscriptions->isEmpty()) {
            return $this->rapport(collect());
        }

        // Classes cibles de l'année suivante, groupées par (niveau_id, serie_id).
        $classesCibles = Classe::query()
            ->where('annee_scolaire_id', $anneeCible->getKey())
            ->whereIn('etablissement_id', $inscriptions->pluck('classe.etablissement_id')->filter()->unique())
            ->with('niveau:id,ordre')
            ->get();

        $dejaInscrits = $anneeCible->inscriptions()->whereIn('eleve_id', $inscriptions->pluck('eleve_id'))->pluck('eleve_id')->all();

        $resultats = DB::transaction(function () use ($inscriptions, $classesCibles, $dejaInscrits, $anneeCible): Collection {
            $resultats = collect();

            foreach ($inscriptions as $inscription) {
                if (in_array($inscription->eleve_id, $dejaInscrits, true)) {
                    $resultats->push(['type' => 'deja_inscrit', 'inscription' => $inscription]);

                    continue;
                }

                $moyenne = $this->moyenneAnnuelle($inscription);

                if ($moyenne === null) {
                    $resultats->push(['type' => 'sans_moyenne', 'inscription' => $inscription]);

                    continue;
                }

                if ($moyenne < self::SEUIL_PASSAGE) {
                    $cycle = $inscription->classe?->niveau?->cycle ?? Cycle::Premier;
                    $type = Decision::depuisMoyenne($moyenne, $cycle) === Decision::Reoriente
                        ? 'reoriente'
                        : 'redoublant';

                    $resultats->push(['type' => $type, 'inscription' => $inscription, 'moyenne' => $moyenne]);

                    continue;
                }

                $classeCible = $this->trouverClasseCible($inscription, $classesCibles);

                if ($classeCible === null) {
                    $resultats->push(['type' => 'non_affecte', 'inscription' => $inscription, 'moyenne' => $moyenne]);

                    continue;
                }

                $inscription = Inscription::query()->create([
                    'eleve_id' => $inscription->eleve_id,
                    'classe_id' => $classeCible->getKey(),
                    'annee_scolaire_id' => $anneeCible->getKey(),
                    'date_inscription' => now()->toDateString(),
                    'statut' => StatutInscription::Actif->value,
                ]);

                $resultats->push([
                    'type' => 'promu',
                    'inscription' => $inscription,
                    'moyenne' => $moyenne,
                    'classe_cible' => $classeCible->nom,
                ]);
            }

            return $resultats;
        });

        return $this->rapport($resultats);
    }

    /**
     * Clôture d'une année scolaire : la marque non active et bascule l'année active
     * sur l'année suivante.
     *
     * Refus explicites (422) :
     *  - l'année comporte encore un trimestre actif : on ne fige pas une année en
     *    cours de décompte, le trimestre doit être clos au préalable ;
     *  - aucune année suivante n'est fournie ou n'existe en base.
     *
     * Idempotent : clôturer une année déjà inactive ne produit aucun effet de bord
     * et ne signale pas d'erreur.
     *
     * @return array{deja_cloturee: bool, annee: string, annee_suivante: ?string}
     */
    public function cloturer(AnneeScolaire $annee, ?AnneeScolaire $anneeSuivante): array
    {
        if (! $annee->active) {
            return [
                'deja_cloturee' => true,
                'annee' => (string) $annee->libelle,
                'annee_suivante' => $anneeSuivante?->libelle,
            ];
        }

        $trimestreActif = $annee->trimestres()->where('actif', true)->orderBy('numero')->first();

        if ($trimestreActif !== null) {
            throw ValidationException::withMessages([
                'annee_scolaire_id' => sprintf(
                    'L\'année scolaire %s comporte encore un trimestre actif (n°%d) : clôturez le trimestre avant de clôturer l\'année.',
                    $annee->libelle,
                    $trimestreActif->numero,
                ),
            ]);
        }

        if ($anneeSuivante === null) {
            throw ValidationException::withMessages([
                'annee_suivante_id' => sprintf(
                    'Aucune année scolaire suivante n\'est fournie : impossible de basculer l\'année active après la clôture de %s.',
                    $annee->libelle,
                ),
            ]);
        }

        DB::transaction(function () use ($annee, $anneeSuivante): void {
            $annee->update(['active' => false]);

            AnneeScolaire::query()
                ->where('active', true)
                ->whereKeyNot($anneeSuivante->getKey())
                ->update(['active' => false]);

            $anneeSuivante->update(['active' => true]);
        });

        return [
            'deja_cloturee' => false,
            'annee' => (string) $annee->libelle,
            'annee_suivante' => (string) $anneeSuivante->libelle,
        ];
    }

    /**
     * @return array{
     *     promus: int,
     *     non_promus: int,
     *     redoublants: int,
     *     reorientes: int,
     *     sans_moyenne: int,
     *     non_affectes: int,
     *     deja_inscrits: int,
     *     promus_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float, classe_cible: string}>,
     *     non_promus_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float}>,
     *     redoublants_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float}>,
     *     reorientes_lignes: list<array{eleve_id: int, nom: string, prenoms: string, classe: string, moyenne: float}>,
     * }
     */
    private function rapport(Collection $resultats): array
    {
        $promus = collect();
        $redoublants = collect();
        $reorientes = collect();

        foreach ($resultats as $r) {
            $inscription = $r['inscription'];
            $eleve = $inscription->eleve ?? (object) ['matricule' => '?', 'nom' => '', 'prenoms' => ''];

            $ligne = [
                'eleve_id' => (int) $inscription->eleve_id,
                'matricule' => (string) $eleve->matricule,
                'nom' => (string) $eleve->nom,
                'prenoms' => (string) $eleve->prenoms,
                'classe' => (string) ($inscription->classe->nom ?? ''),
            ];

            if ($r['type'] === 'promu') {
                $promus->push($ligne + ['moyenne' => round($r['moyenne'], 2), 'classe_cible' => $r['classe_cible']]);
            } elseif ($r['type'] === 'redoublant') {
                $redoublants->push($ligne + ['moyenne' => round($r['moyenne'], 2)]);
            } elseif ($r['type'] === 'reoriente') {
                $reorientes->push($ligne + ['moyenne' => round($r['moyenne'], 2)]);
            }
        }

        $nonPromus = $redoublants->merge($reorientes);

        return [
            'promus' => $promus->count(),
            'non_promus' => $nonPromus->count(),
            'redoublants' => $redoublants->count(),
            'reorientes' => $reorientes->count(),
            'sans_moyenne' => $resultats->where('type', 'sans_moyenne')->count(),
            'non_affectes' => $resultats->where('type', 'non_affecte')->count(),
            'deja_inscrits' => $resultats->where('type', 'deja_inscrit')->count(),
            'promus_lignes' => $promus->values()->all(),
            'non_promus_lignes' => $nonPromus->values()->all(),
            'redoublants_lignes' => $redoublants->values()->all(),
            'reorientes_lignes' => $reorientes->values()->all(),
        ];
    }

    /** Moyenne annuelle de l'élève pour l'année (bulletin T2 avec moyenne_annuelle, sinon MG moyenne). */
    private function moyenneAnnuelle(Inscription $inscription): ?float
    {
        $bulletins = $inscription->bulletins()
            ->with('trimestre:id,numero')
            ->whereHas('trimestre', fn ($q) => $q->where('annee_scolaire_id', $inscription->annee_scolaire_id))
            ->orderBy('trimestre_id')
            ->get();

        $annuelle = $bulletins->firstWhere(fn ($b) => $b->moyenne_annuelle !== null)?->moyenne_annuelle;

        if ($annuelle !== null) {
            return (float) $annuelle;
        }

        $moyennes = $bulletins->pluck('moyenne_generale')->filter();

        return $moyennes->isEmpty() ? null : round((float) $moyennes->avg(), 2);
    }

    /**
     * Classe du niveau suivant (même établissement, année cible, même série
     * pour le second cycle).
     */
    private function trouverClasseCible(Inscription $inscription, Collection $classesCibles): ?Classe
    {
        $classeActuelle = $inscription->classe;

        if ($classeActuelle === null || $classeActuelle->niveau === null) {
            return null;
        }

        $niveauSuivant = Niveau::query()
            ->where('ordre', (int) $classeActuelle->niveau->ordre + 1)
            ->first();

        if ($niveauSuivant === null) {
            return null;
        }

        $candidates = $classesCibles
            ->where('niveau_id', $niveauSuivant->getKey())
            ->where('etablissement_id', $classeActuelle->etablissement_id);

        if ($classeActuelle->serie_id !== null) {
            $candidates = $candidates->where('serie_id', $classeActuelle->serie_id);

            if ($candidates->isEmpty()) {
                $candidates = $classesCibles
                    ->where('niveau_id', $niveauSuivant->getKey())
                    ->where('etablissement_id', $classeActuelle->etablissement_id);
            }
        }

        return $candidates->first();
    }
}
