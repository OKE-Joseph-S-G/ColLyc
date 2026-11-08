<?php

namespace App\Http\Controllers;

use App\Enums\BlocageNotes;
use App\Models\AnneeScolaire;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AnneeScolaireController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /** Crée une nouvelle année scolaire et ses trois trimestres. */
    public function store(Request $request): JsonResponse
    {
        $valides = $request->validate([
            'libelle' => ['required', 'string', 'max:15', 'unique:annee_scolaires,libelle'],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'active' => ['nullable', 'boolean'],
        ]);

        [$debut, $fin] = $this->datesAnnee(
            $valides['libelle'],
            $valides['date_debut'] ?? null,
            $valides['date_fin'] ?? null,
        );

        $annee = AnneeScolaire::query()->create([
            'libelle' => $valides['libelle'],
            'date_debut' => $debut->toDateString(),
            'date_fin' => $fin->toDateString(),
            'active' => false,
        ]);

        [$t1Debut, $t1Fin, $t2Debut, $t2Fin, $t3Debut] = $this->decouperTrimestres($debut, $fin);

        foreach ([[1, $t1Debut, $t1Fin], [2, $t2Debut, $t2Fin], [3, $t3Debut, $fin]] as [$numero, $d, $f]) {
            $annee->trimestres()->create([
                'numero' => $numero,
                'date_debut' => $d->toDateString(),
                'date_fin' => $f->toDateString(),
                'actif' => false,
            ]);
        }

        if (filter_var($valides['active'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->activer($annee);
        }

        $this->notifications->notifierDirectionDeLEtablissement(
            $annee->etablissement_id,
            'Année scolaire créée',
            "L'année scolaire {$annee->libelle} a été ajoutée avec ses trois trimestres.",
            'calendar',
            'info',
            ['Année' => $annee->libelle],
        );

        return response()->json([
            'data' => $this->format($annee),
            'message' => "Année scolaire {$annee->libelle} créée avec ses trois trimestres.",
        ], 201);
    }

    /** Modifie une année scolaire existante (libellé, dates, statut). */
    public function update(Request $request, AnneeScolaire $annee): JsonResponse
    {
        $valides = $request->validate([
            'libelle' => ['nullable', 'string', 'max:15', Rule::unique('annee_scolaires', 'libelle')->ignore($annee->id)],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'active' => ['nullable', 'boolean'],
            // Réglages de modification des notes (gérés par la direction).
            'delai_modification_notes_semaines' => ['nullable', 'integer', 'min:0', 'max:52'],
            'date_limite_modification_notes' => ['nullable', 'date'],
            'blocage_notes' => ['nullable', Rule::enum(BlocageNotes::class)],
        ]);

        if (array_key_exists('active', $valides)) {
            if (filter_var($valides['active'], FILTER_VALIDATE_BOOLEAN)) {
                $this->activer($annee);
            } else {
                $annee->update(['active' => false]);
            }
            unset($valides['active']);
        }

        $annee->update($valides);

        $this->notifications->notifierDirectionDeLEtablissement(
            $annee->etablissement_id,
            'Année scolaire modifiée',
            "L'année scolaire {$annee->libelle} a été mise à jour.",
            'calendar',
            'info',
            ['Année' => $annee->libelle, 'Statut' => $annee->active ? 'En cours' : 'Terminée'],
        );

        return response()->json([
            'data' => $this->format($annee),
            'message' => "Année scolaire {$annee->libelle} mise à jour.",
        ]);
    }

    /** Désactive toutes les autres années, puis active celle-ci. */
    private function activer(AnneeScolaire $annee): void
    {
        AnneeScolaire::query()
            ->where('active', true)
            ->whereKeyNot($annee->id)
            ->update(['active' => false]);

        $annee->update(['active' => true]);
    }

    /** @return array{Carbon, Carbon} */
    private function datesAnnee(string $libelle, ?string $debut, ?string $fin): array
    {
        if ($debut && $fin) {
            return [Carbon::parse($debut), Carbon::parse($fin)];
        }

        if (preg_match('/^(\d{4})-\d{4}$/', $libelle, $correspondances)) {
            $annee = (int) $correspondances[1];

            return [
                Carbon::create($annee, 9, 15),
                Carbon::create($annee + 1, 7, 15),
            ];
        }

        $aujourdhui = Carbon::now();

        return [
            $debut ? Carbon::parse($debut) : $aujourdhui,
            $fin ? Carbon::parse($fin) : $aujourdhui->copy()->addYear(),
        ];
    }

    /** @return array{Carbon, Carbon, Carbon, Carbon, Carbon} */
    private function decouperTrimestres(Carbon $debut, Carbon $fin): array
    {
        $t1Fin = $debut->copy()->addMonths(3)->subDay();
        $t2Debut = $t1Fin->copy()->addDay();
        $t2Fin = $t2Debut->copy()->addMonths(3)->subDay();
        $t3Debut = $t2Fin->copy()->addDay();

        return [$debut, $t1Fin, $t2Debut, $t2Fin, $t3Debut];
    }

    /** @return array<string, mixed> */
    private function format(AnneeScolaire $annee): array
    {
        return [
            'id' => $annee->id,
            'annee' => $annee->libelle,
            'libelle' => $annee->libelle,
            'debut' => $annee->date_debut?->toDateString(),
            'fin' => $annee->date_fin?->toDateString(),
            'delai_modification_notes_semaines' => (int) $annee->delai_modification_notes_semaines,
            'date_limite_modification_notes' => $annee->date_limite_modification_notes?->toDateString(),
            'blocage_notes' => ($annee->blocage_notes ?? BlocageNotes::Tous)->value,
            'blocage_notes_label' => ($annee->blocage_notes ?? BlocageNotes::Tous)->label(),
            'actif' => $annee->active,
            'statut' => $annee->active ? 'En cours' : 'Terminée',
        ];
    }
}
