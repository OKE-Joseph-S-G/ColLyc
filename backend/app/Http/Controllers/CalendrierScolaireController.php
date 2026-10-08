<?php

namespace App\Http\Controllers;

use App\Enums\JourFerieCategorie;
use App\Enums\PeriodeNonCoursType;
use App\Http\Resources\JourFerieResource;
use App\Http\Resources\PeriodeNonCoursResource;
use App\Http\Resources\TrimestreResource;
use App\Models\JourFerie;
use App\Models\PeriodeNonCours;
use App\Services\CalendrierScolaireService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CalendrierScolaireController extends Controller
{
    public function __construct(
        private readonly CalendrierScolaireService $calendrier,
    ) {}

    /**
     * Calendrier officiel de l'année scolaire active : trimestres, jours fériés
     * et périodes non-cours, plus l'état du jour et la prochaine date de report.
     *
     * Le jour peut être forcé par `?date=YYYY-MM-DD` (utile pour la prévisualisation
     * d'un report) ; par défaut c'est la date du jour.
     */
    public function index(Request $request): JsonResponse
    {
        $valides = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $annee = $this->calendrier->anneeActive();
        $jour = Carbon::parse($valides['date'] ?? Carbon::now()->toDateString())->startOfDay();
        $etat = $this->calendrier->evaluer($jour);

        $trimestres = $annee === null
            ? collect()
            : $annee->trimestres()->get();
        $joursFeries = JourFerie::query()
            ->where(function ($query) use ($annee): void {
                $query->where('annee_scolaire_id', $annee?->getKey())
                    ->orWhereNull('annee_scolaire_id');
            })
            ->orderBy('date')
            ->get();
        $periodes = PeriodeNonCours::query()
            ->where('annee_scolaire_id', $annee?->getKey())
            ->orderBy('date_debut')
            ->get();

        return response()->json([
            'data' => [
                'annee' => $annee === null ? null : [
                    'id' => $annee->id,
                    'libelle' => $annee->libelle,
                    'debut' => $annee->date_debut?->toDateString(),
                    'fin' => $annee->date_fin?->toDateString(),
                    'actif' => (bool) $annee->active,
                ],
                'regles' => [
                    'jours_ouvres' => array_map(intval(...), (array) config('calendrier.jours_ouvres')),
                    'samedi_rattrapage_autorise' => (bool) config('calendrier.samedi_rattrapage_autorise'),
                    'autoriser_notes_jours_non_ouvres' => (bool) config('calendrier.autoriser_notes_jours_non_ouvres'),
                    'autoriser_absences_jours_non_ouvres' => (bool) config('calendrier.autoriser_absences_jours_non_ouvres'),
                ],
                'trimestres' => TrimestreResource::collection($trimestres),
                'jours_feries' => JourFerieResource::collection($joursFeries),
                'periodes_non_cours' => PeriodeNonCoursResource::collection($periodes),
                'options' => [
                    'categories_jour_ferie' => array_map(
                        fn (JourFerieCategorie $categorie): array => ['value' => $categorie->value, 'label' => $categorie->label()],
                        JourFerieCategorie::cases(),
                    ),
                    'types_periode' => array_map(
                        fn (PeriodeNonCoursType $type): array => ['value' => $type->value, 'label' => $type->label()],
                        PeriodeNonCoursType::cases(),
                    ),
                ],
                'jour' => [
                    'date' => $jour->toDateString(),
                    'jour_ouvre' => $etat['jour_ouvre'],
                    'jour_cours' => $etat['jour_cours'],
                    'samedi' => $etat['samedi'],
                    'autorise_rattrapage' => $etat['autorise_rattrapage'],
                    'motif_refus' => $etat['motif_refus'],
                    'trimestre' => $etat['trimestre']?->numero,
                ],
                'prochain_jour_ouvre' => $this->calendrier->prochainJourOuvre($jour)->toDateString(),
            ],
        ]);
    }

    /**
     * État d'une date arbitraire : sert aux écrans de saisie de notes et d'absences
     * pour afficher la raison d'un refus ou proposer une date de report.
     */
    public function jour(Request $request): JsonResponse
    {
        $valides = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $jour = Carbon::parse($valides['date'] ?? Carbon::now()->toDateString())->startOfDay();
        $etat = $this->calendrier->evaluer($jour);

        return response()->json([
            'data' => [
                'date' => $jour->toDateString(),
                'jour_ouvre' => $etat['jour_ouvre'],
                'jour_cours' => $etat['jour_cours'],
                'samedi' => $etat['samedi'],
                'autorise_rattrapage' => $etat['autorise_rattrapage'],
                'motif_refus' => $etat['motif_refus'],
                'trimestre' => $this->calendrier->trimestreDe($jour)?->numero,
                'periode' => $etat['periode'] === null ? null : [
                    'id' => $etat['periode']->id,
                    'libelle' => $etat['periode']->libelle,
                    'type' => $etat['periode']->type?->value,
                ],
                'fete' => $etat['fete'] === null ? null : [
                    'id' => $etat['fete']->id,
                    'libelle' => $etat['fete']->libelle,
                    'categorie' => $etat['fete']->categorie?->value,
                ],
                'prochain_jour_ouvre' => $this->calendrier->prochainJourOuvre($jour)->toDateString(),
            ],
        ]);
    }
}
