<?php

namespace App\Http\Controllers;

use App\Enums\AudienceAnnonce;
use App\Enums\Role;
use App\Models\Annonce;
use App\Models\AnnonceLecture;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Messagerie interne : la direction publie des annonces lues par les
 * enseignants et/ou les parents. Les destinataires marquent leur lecture
 * (accusé visible par la direction) et un compteur de non-lus alimente le
 * rafraîchissement périodique du frontend.
 */
final class AnnonceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $utilisateur = $request->user();

        if ($this->estDirection($utilisateur)) {
            return $this->listerPourDirection();
        }

        return $this->listerPourDestinataire($utilisateur);
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'titre' => ['required', 'string', 'max:150'],
            'contenu' => ['required', 'string', 'max:5000'],
            'audience' => ['required', Rule::enum(AudienceAnnonce::class)],
        ]);

        $annonce = Annonce::query()->create([
            'auteur_id' => $request->user()->getKey(),
            'titre' => $donnees['titre'],
            'contenu' => $donnees['contenu'],
            'audience' => $donnees['audience'],
            'publie_le' => now(),
        ]);

        return response()->json([
            'data' => $this->presenterPourDirection($annonce, $this->comptesDestinataires()),
        ], 201);
    }

    public function show(Request $request, Annonce $annonce): JsonResponse
    {
        $utilisateur = $request->user();

        if ($this->estDirection($utilisateur)) {
            return response()->json([
                'data' => [
                    ...$this->presenterPourDirection($annonce, $this->comptesDestinataires()),
                    'destinataires' => $this->destinataires($annonce),
                ],
            ]);
        }

        if (! $annonce->audience->visiblePour($utilisateur->role)) {
            abort(404);
        }

        return response()->json([
            'data' => [
                ...$this->presenter($annonce),
                'lue' => $this->aEteLue($annonce, $utilisateur),
            ],
        ]);
    }

    public function marquerLue(Request $request, Annonce $annonce): JsonResponse
    {
        $utilisateur = $request->user();

        if (! $annonce->audience->visiblePour($utilisateur->role)) {
            abort(404);
        }

        AnnonceLecture::query()->firstOrCreate(
            ['annonce_id' => $annonce->getKey(), 'user_id' => $utilisateur->getKey()],
            ['lu_le' => now()],
        );

        return response()->json(['ok' => true]);
    }

    public function nonLues(Request $request): JsonResponse
    {
        $utilisateur = $request->user();
        $dejaLues = AnnonceLecture::query()
            ->where('user_id', $utilisateur->getKey())
            ->select('annonce_id');

        $nombre = Annonce::query()
            ->whereIn('audience', $this->valeurAudiences($utilisateur->role))
            ->whereNotIn('id', $dejaLues)
            ->count();

        return response()->json(['nombre' => $nombre]);
    }

    public function destroy(Annonce $annonce): JsonResponse
    {
        $annonce->delete();

        return response()->noContent();
    }

    private function listerPourDirection(): JsonResponse
    {
        $comptes = $this->comptesDestinataires();

        $donnees = Annonce::query()
            ->with('auteur:id,name')
            ->withCount('lectures')
            ->orderByDesc('publie_le')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Annonce $annonce): array => $this->presenterPourDirection($annonce, $comptes));

        return response()->json(['data' => $donnees]);
    }

    private function listerPourDestinataire(User $utilisateur): JsonResponse
    {
        $lues = AnnonceLecture::query()
            ->where('user_id', $utilisateur->getKey())
            ->pluck('annonce_id')
            ->all();

        $donnees = Annonce::query()
            ->whereIn('audience', $this->valeurAudiences($utilisateur->role))
            ->with('auteur:id,name')
            ->orderByDesc('publie_le')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Annonce $annonce): array => [
                ...$this->presenter($annonce),
                'lue' => in_array($annonce->getKey(), $lues, true),
            ]);

        return response()->json(['data' => $donnees]);
    }

    /** @return list<array<string, mixed>> */
    private function destinataires(Annonce $annonce): array
    {
        $lectures = $annonce->lectures()->pluck('lu_le', 'user_id');

        return User::query()
            ->whereIn('role', $this->valeurRoles($annonce->audience))
            ->whereNull('desactive_le')
            ->orderBy('name')
            ->get()
            ->map(fn (User $utilisateur): array => [
                'id' => $utilisateur->getKey(),
                'nom' => $utilisateur->name,
                'role' => $utilisateur->role->value,
                'role_libelle' => $utilisateur->role->label(),
                'lue' => $lectures->has($utilisateur->getKey()),
                'lu_le' => $lectures->get($utilisateur->getKey())?->toIso8601String(),
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private function presenter(Annonce $annonce): array
    {
        return [
            'id' => $annonce->getKey(),
            'titre' => $annonce->titre,
            'contenu' => $annonce->contenu,
            'audience' => $annonce->audience->value,
            'audience_libelle' => $annonce->audience->label(),
            'auteur' => $annonce->auteur?->name,
            'publie_le' => $annonce->publie_le?->toIso8601String(),
            'publie_le_humain' => $annonce->publie_le?->diffForHumans(),
        ];
    }

    /** @param  array<string, int>  $comptes */
    private function presenterPourDirection(Annonce $annonce, array $comptes): array
    {
        return [
            ...$this->presenter($annonce),
            'destinataires_count' => $comptes[$annonce->audience->value] ?? 0,
            'lectures_count' => (int) ($annonce->lectures_count ?? $annonce->lectures()->count()),
        ];
    }

    /**
     * Nombre de destinataires par audience, calculé en une passe.
     *
     * @return array<string, int>
     */
    private function comptesDestinataires(): array
    {
        $parRole = User::query()
            ->whereNull('desactive_le')
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        /** @var Collection<string, int|string> $parRole */
        $pour = fn (Role $role): int => (int) ($parRole[$role->value] ?? 0);

        return (new Collection(AudienceAnnonce::cases()))
            ->mapWithKeys(fn (AudienceAnnonce $audience): array => [
                $audience->value => (new Collection($audience->roles()))->sum($pour),
            ])
            ->all();
    }

    private function aEteLue(Annonce $annonce, User $utilisateur): bool
    {
        return AnnonceLecture::query()
            ->where('annonce_id', $annonce->getKey())
            ->where('user_id', $utilisateur->getKey())
            ->exists();
    }

    /** @return list<string> */
    private function valeurAudiences(Role $role): array
    {
        return (new Collection(AudienceAnnonce::cases()))
            ->filter(fn (AudienceAnnonce $audience): bool => $audience->visiblePour($role))
            ->map(fn (AudienceAnnonce $audience): string => $audience->value)
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function valeurRoles(AudienceAnnonce $audience): array
    {
        return array_map(static fn (Role $role): string => $role->value, $audience->roles());
    }

    private function estDirection(User $utilisateur): bool
    {
        return in_array($utilisateur->role, [Role::Directeur, Role::Censeur], true);
    }
}
