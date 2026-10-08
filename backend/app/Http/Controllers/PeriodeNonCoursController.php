<?php

namespace App\Http\Controllers;

use App\Enums\PeriodeNonCoursType;
use App\Http\Resources\PeriodeNonCoursResource;
use App\Models\AnneeScolaire;
use App\Models\PeriodeNonCours;
use App\Models\Trimestre;
use App\Rules\ExisteDansLePerimetre;
use App\Services\CalendrierScolaireService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PeriodeNonCoursController extends Controller
{
    public function __construct(
        private readonly CalendrierScolaireService $calendrier,
    ) {}

    /**
     * Crée une période non-cours et invalide le cache du calendrier pour toutes les
     * années qu'elle couvre (une période de grandes vacances peut chevaucher deux ans).
     */
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate($this->regles($request));

        $periode = PeriodeNonCours::query()->create($donnees);

        $this->calendrier->oublierCacheDe($periode->date_debut, $periode->date_fin);

        return (new PeriodeNonCoursResource($periode))->response()->setStatusCode(201);
    }

    public function update(Request $request, PeriodeNonCours $periodeNonCours): PeriodeNonCoursResource
    {
        $donnees = $request->validate($this->regles($request, $periodeNonCours));

        $debutAvant = $periodeNonCours->date_debut->toDateString();
        $finAvant = $periodeNonCours->date_fin->toDateString();
        $periodeNonCours->update($donnees);

        $this->calendrier->oublierCacheDe(
            min($debutAvant, $periodeNonCours->date_debut->toDateString()),
            max($finAvant, $periodeNonCours->date_fin->toDateString()),
        );

        return new PeriodeNonCoursResource($periodeNonCours->fresh());
    }

    public function destroy(PeriodeNonCours $periodeNonCours): JsonResponse
    {
        $debut = $periodeNonCours->date_debut;
        $fin = $periodeNonCours->date_fin;
        $periodeNonCours->delete();

        $this->calendrier->oublierCacheDe($debut, $fin);

        return response()->json([], 204);
    }

    /** @return array<string, mixed> */
    private function regles(Request $request, ?PeriodeNonCours $periode = null): array
    {
        return [
            'libelle' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(PeriodeNonCoursType::class)],
            'date_debut' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique('periodes_non_cours', 'date_debut')
                    ->where(fn ($query) => $query
                        ->where('annee_scolaire_id', $request->input('annee_scolaire_id'))
                        ->where('type', $request->input('type')))
                    ->ignore($periode?->getKey()),
            ],
            'date_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'annee_scolaire_id' => ['required', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
            'trimestre_id' => ['nullable', 'integer', new ExisteDansLePerimetre(Trimestre::class, 'trimestre')],
            'jours_ouvres_inclus' => ['sometimes', 'boolean'],
        ];
    }
}
