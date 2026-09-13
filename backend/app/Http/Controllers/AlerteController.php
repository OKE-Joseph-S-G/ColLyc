<?php

namespace App\Http\Controllers;

use App\Models\AlerteEnvoyee;
use App\Models\ConfigAlerte;
use App\Services\AlertesIaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AlerteController extends Controller
{
    public function __construct(private readonly AlertesIaService $alertes) {}

    public function configuration(): JsonResponse
    {
        return response()->json(['data' => ConfigAlerte::configuration()]);
    }

    public function mettreAJourConfiguration(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'seuil_moyenne' => ['required', 'numeric', 'min:0', 'max:20'],
            'seuil_conduite' => ['required', 'numeric', 'min:0', 'max:20'],
            'seuil_absences' => ['required', 'integer', 'min:1', 'max:100'],
            'notifier_absences' => ['sometimes', 'boolean'],
            'notifier_decrochage' => ['sometimes', 'boolean'],
            'canal' => ['required', Rule::in(['email', 'sms'])],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $config = ConfigAlerte::configuration();
        $config->update($donnees);

        return response()->json(['data' => $config->refresh()]);
    }

    public function historique(): JsonResponse
    {
        $alertes = AlerteEnvoyee::query()
            ->with(['eleve' => fn ($q) => $q->with(['inscriptions' => fn ($qq) => $qq->with('classe')])])
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (AlerteEnvoyee $alerte): array => [
                'id' => $alerte->id,
                'eleve_id' => $alerte->eleve_id,
                'eleve' => trim(($alerte->eleve->prenoms ?? '').' '.($alerte->eleve->nom ?? '')),
                'classe' => $alerte->eleve->inscriptions->first()?->classe?->nom,
                'type' => $alerte->type,
                'canal' => $alerte->canal,
                'periode' => $alerte->periode,
                'detail' => $alerte->detail,
                'destinataire' => $alerte->destinataire,
                'envoyee_le' => $alerte->created_at?->diffForHumans(),
            ]);

        return response()->json(['data' => $alertes]);
    }

    public function executer(Request $request): JsonResponse
    {
        $resultat = $this->alertes->analyser($request->boolean('forcer'));

        return response()->json(['data' => $resultat]);
    }
}
