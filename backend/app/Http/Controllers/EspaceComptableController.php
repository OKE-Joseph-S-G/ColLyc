<?php

namespace App\Http\Controllers;

use App\Enums\CategorieDepense;
use App\Models\AnneeScolaire;
use App\Models\Depense;
use App\Models\Eleve;
use App\Models\Frais;
use App\Models\Paiement;
use Illuminate\Http\JsonResponse;

/**
 * Tableau de bord de l'espace comptable.
 *
 * Le comptable n'a pas besoin des moyennes de classe ni des bulletins : son
 * écran répond à quatre questions de caisse — combien est entré, combien reste
 * dû, combien est sorti, et que reste-t-il en espèces. Les montants viennent
 * des mêmes tables que la scolarité, pour qu'un chiffre affiché ici ne
 * contredise jamais le journal des paiements.
 */
final class EspaceComptableController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $annee = AnneeScolaire::query()
            ->where('active', true)
            ->first()
            ?? AnneeScolaire::query()->orderByDesc('id')->first();

        $anneeId = $annee?->id;
        $fraisIds = Frais::query()
            ->when($anneeId, fn ($q) => $q->where('annee_scolaire_id', $anneeId))
            ->pluck('id');
        $totalFraisAnnee = (int) Frais::query()
            ->when($anneeId, fn ($q) => $q->where('annee_scolaire_id', $anneeId))
            ->sum('montant');

        $paiementsAnnee = Paiement::query()
            ->where('statut', 'paye')
            ->whereIn('frais_id', $fraisIds);

        $totalPaye = (int) (clone $paiementsAnnee)->sum('montant');

        $eleves = Eleve::query()
            ->withSum(
                ['paiements as montant_paye' => fn ($q) => $q->whereIn('frais_id', $fraisIds)->where('statut', 'paye')],
                'montant',
            )
            ->get();

        $totalRestant = (int) $eleves->sum(
            fn (Eleve $eleve): int => max(0, $totalFraisAnnee - (int) ($eleve->montant_paye ?? 0)),
        );
        $totalAttendu = $totalPaye + $totalRestant;
        $elevesImpayes = $eleves->filter(
            fn (Eleve $eleve): bool => max(0, $totalFraisAnnee - (int) ($eleve->montant_paye ?? 0)) > 0,
        )->count();

        $debutAnnee = $annee?->date_debut?->toDateString() ?? now()->startOfYear()->toDateString();
        $finAnnee = $annee?->date_fin?->toDateString() ?? now()->endOfYear()->toDateString();

        $depensesAnnee = Depense::query()->whereBetween('date_depense', [$debutAnnee, $finAnnee]);

        $paiementsJour = Paiement::query()
            ->where('statut', 'paye')
            ->whereDate('date_paiement', now()->toDateString());
        $paiementsMois = Paiement::query()
            ->where('statut', 'paye')
            ->whereBetween('date_paiement', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
        $depensesJour = Depense::query()->whereDate('date_depense', now()->toDateString());
        $depensesMois = Depense::query()
            ->whereBetween('date_depense', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);

        $encaisseEspecesAnnee = (int) Paiement::query()
            ->where('statut', 'paye')
            ->whereIn('frais_id', $fraisIds)
            ->where('mode_paiement', 'especes')
            ->sum('montant');
        $depenseEspecesAnnee = (int) Depense::query()
            ->whereBetween('date_depense', [$debutAnnee, $finAnnee])
            ->where('mode_paiement', 'especes')
            ->sum('montant');

        return response()->json([
            'annee' => $annee === null ? null : [
                'id' => $annee->id,
                'libelle' => $annee->libelle,
                'date_debut' => $annee->date_debut?->toDateString(),
                'date_fin' => $annee->date_fin?->toDateString(),
            ],
            'aujourd_hui' => [
                'date' => now()->toDateString(),
                'encaissements' => (int) (clone $paiementsJour)->sum('montant'),
                'depenses' => (int) (clone $depensesJour)->sum('montant'),
                'solde' => (int) (clone $paiementsJour)->sum('montant') - (int) (clone $depensesJour)->sum('montant'),
            ],
            'mois' => [
                'encaissements' => (int) (clone $paiementsMois)->sum('montant'),
                'depenses' => (int) (clone $depensesMois)->sum('montant'),
                'solde' => (int) (clone $paiementsMois)->sum('montant') - (int) (clone $depensesMois)->sum('montant'),
            ],
            'annee_totaux' => [
                'frais_attendus_par_eleve' => $totalFraisAnnee,
                'paiements' => $totalPaye,
                'depenses' => (int) (clone $depensesAnnee)->sum('montant'),
                'solde_especes' => $encaisseEspecesAnnee - $depenseEspecesAnnee,
                'encaisse_especes' => $encaisseEspecesAnnee,
                'depense_especes' => $depenseEspecesAnnee,
            ],
            'recouvrement' => [
                'total_attendu' => $totalAttendu,
                'total_paye' => $totalPaye,
                'total_restant' => $totalRestant,
                'eleves' => $eleves->count(),
                'eleves_impayes' => $elevesImpayes,
                'taux_recouvrement' => $totalAttendu > 0 ? (int) round(($totalPaye / $totalAttendu) * 100) : null,
            ],
            'repartition_modes' => (clone $paiementsAnnee)
                ->selectRaw('mode_paiement, SUM(montant) as total, COUNT(*) as nombre')
                ->groupBy('mode_paiement')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($ligne): array => [
                    'mode_paiement' => $ligne->mode_paiement,
                    'total' => (int) $ligne->total,
                    'nombre' => (int) $ligne->nombre,
                ])
                ->values(),
            'depenses_par_categorie' => (clone $depensesAnnee)
                ->selectRaw('categorie, SUM(montant) as total, COUNT(*) as nombre')
                ->groupBy('categorie')
                ->get()
                ->map(fn (Depense $ligne): array => [
                    'categorie' => $ligne->categorie->value,
                    'libelle' => $ligne->categorie->label(),
                    'total' => (int) $ligne->total,
                    'nombre' => (int) $ligne->nombre,
                ])
                ->sortByDesc('total')
                ->values(),
            'journal_caisse' => $this->journalCaisse(),
            'derniers_paiements' => (clone $paiementsAnnee)
                ->with(['eleve:id,matricule,nom,prenoms', 'frais:id,libelle'])
                ->orderByDesc('date_paiement')
                ->orderByDesc('id')
                ->limit(6)
                ->get()
                ->map(fn (Paiement $paiement): array => [
                    'id' => $paiement->id,
                    'montant' => $paiement->montant,
                    'date_paiement' => $paiement->date_paiement->toDateString(),
                    'mode_paiement' => $paiement->mode_paiement,
                    'recu_numero' => $paiement->recu_numero,
                    'eleve_nom' => trim(($paiement->eleve?->prenoms ?? '').' '.($paiement->eleve?->nom ?? '')),
                    'matricule' => $paiement->eleve?->matricule,
                    'frais_libelle' => $paiement->frais?->libelle,
                ]),
            'dernieres_depenses' => (clone $depensesAnnee)
                ->orderByDesc('date_depense')
                ->orderByDesc('id')
                ->limit(6)
                ->get()
                ->map(fn (Depense $depense): array => [
                    'id' => $depense->id,
                    'categorie' => $depense->categorie->value,
                    'categorie_libelle' => $depense->categorie->label(),
                    'libelle' => $depense->libelle,
                    'montant' => $depense->montant,
                    'date_depense' => $depense->date_depense->toDateString(),
                    'mode_paiement' => $depense->mode_paiement,
                ]),
            'echeances_proches' => Frais::query()
                ->when($anneeId, fn ($q) => $q->where('annee_scolaire_id', $anneeId))
                ->whereNotNull('echeance')
                ->whereBetween('echeance', [now()->toDateString(), now()->addDays(30)->toDateString()])
                ->orderBy('echeance')
                ->get()
                ->map(fn (Frais $frais): array => [
                    'id' => $frais->id,
                    'libelle' => $frais->libelle,
                    'montant' => $frais->montant,
                    'echeance' => $frais->echeance?->toDateString(),
                ]),
            'categories' => CategorieDepense::options(),
            'modes_paiement' => DepenseController::MODES_PAIEMENT,
        ]);
    }

    /**
     * Entrées et sorties des quatorze derniers jours, pour la petite courbe de
     * caisse. Deux requêtes agrégées suffisent : inutile de charger chaque
     * paiement pour additionner des journées.
     *
     * @return array<int, array{jour: string, entrees: int, sorties: int, solde: int}>
     */
    private function journalCaisse(): array
    {
        $debut = now()->subDays(13)->startOfDay()->toDateString();

        $entrees = Paiement::query()
            ->where('statut', 'paye')
            ->whereDate('date_paiement', '>=', $debut)
            ->selectRaw('date_paiement as jour, SUM(montant) as total')
            ->groupBy('date_paiement')
            ->pluck('total', 'jour');

        $sorties = Depense::query()
            ->whereDate('date_depense', '>=', $debut)
            ->selectRaw('date_depense as jour, SUM(montant) as total')
            ->groupBy('date_depense')
            ->pluck('total', 'jour');

        $journal = [];

        for ($i = 13; $i >= 0; $i--) {
            $jour = now()->subDays($i)->toDateString();
            $entree = (int) ($entrees[$jour] ?? 0);
            $sortie = (int) ($sorties[$jour] ?? 0);

            $journal[] = [
                'jour' => $jour,
                'entrees' => $entree,
                'sorties' => $sortie,
                'solde' => $entree - $sortie,
            ];
        }

        return $journal;
    }
}
