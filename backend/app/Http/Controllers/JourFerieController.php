<?php

namespace App\Http\Controllers;

use App\Enums\JourFerieCategorie;
use App\Http\Resources\JourFerieResource;
use App\Models\AnneeScolaire;
use App\Models\JourFerie;
use App\Rules\ExisteDansLePerimetre;
use App\Services\CalendrierScolaireService;
use App\Services\ContexteEtablissement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class JourFerieController extends Controller
{
    public function __construct(
        private readonly CalendrierScolaireService $calendrier,
    ) {}

    /**
     * Crée un jour férié et invalide le cache du calendrier pour l'année concernée.
     */
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate($this->regles());

        $jourFerie = JourFerie::query()->create($donnees);

        $this->calendrier->oublierCacheDe($jourFerie->date, $jourFerie->date);

        return (new JourFerieResource($jourFerie))->response()->setStatusCode(201);
    }

    public function update(Request $request, JourFerie $jourFerie): JourFerieResource
    {
        $donnees = $request->validate($this->regles($jourFerie));

        $ancienneDate = $jourFerie->date->toDateString();
        $jourFerie->update($donnees);

        // L'ancienne comme la nouvelle date peuvent être sur deux années civiles.
        $this->calendrier->oublierCacheDe($ancienneDate, $jourFerie->date);

        return new JourFerieResource($jourFerie->fresh());
    }

    public function destroy(JourFerie $jourFerie): JsonResponse
    {
        $date = $jourFerie->date;
        $jourFerie->delete();

        $this->calendrier->oublierCacheDe($date, $date);

        return response()->json([], 204);
    }

    /** @return array<string, mixed> */
    private function regles(?JourFerie $jourFerie = null): array
    {
        return [
            'date' => [
                'required',
                'date_format:Y-m-d',
                // Un jour férié est unique par établissement, pas dans toute la
                // base : sans ce critère, la fête d'une école est refusée parce
                // qu'une autre l'a déclarée le même jour.
                Rule::unique('jours_feries', 'date')
                    ->where('etablissement_id', ContexteEtablissement::etablissementId())
                    ->ignore($jourFerie?->getKey()),
            ],
            'libelle' => ['required', 'string', 'max:150'],
            'categorie' => ['required', Rule::enum(JourFerieCategorie::class)],
            'chome' => ['sometimes', 'boolean'],
            'annee_scolaire_id' => ['nullable', 'integer', new ExisteDansLePerimetre(AnneeScolaire::class)],
        ];
    }
}
