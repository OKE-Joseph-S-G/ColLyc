<?php

namespace App\Http\Controllers;

use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Note;
use App\Models\Trimestre;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $classesCount = Classe::count();
        $elevesCount = Eleve::count();
        $notesCount = Note::count();

        $trimestreActif = Trimestre::where('actif', true)->first()
            ?? Trimestre::orderBy('id', 'desc')->first();
        $annee = ($trimestreActif && $trimestreActif->anneeScolaire) ? $trimestreActif->anneeScolaire->libelle : '—';
        $trimNumero = $trimestreActif ? "T{$trimestreActif->numero}" : '—';

        // =====================================================
        // Moyennes par classe (données RÉELLES uniquement)
        // =====================================================
        $moyParClasse = Note::join('evaluations', 'notes.evaluation_id', '=', 'evaluations.id')
            ->join('inscriptions', 'notes.inscription_id', '=', 'inscriptions.id')
            ->join('classes', 'inscriptions.classe_id', '=', 'classes.id')
            ->selectRaw('classes.nom as classe_nom, ROUND(AVG(notes.valeur), 2) as moyenne')
            ->groupBy('classes.id', 'classes.nom')
            ->orderBy('classes.id')
            ->get();

        $labelsNiveau = $moyParClasse->pluck('classe_nom')->toArray();
        $moyParNiveauData = $moyParClasse->pluck('moyenne')->map(fn ($v) => round((float) $v, 1))->toArray();

        // Moyenne générale réelle de tout l'établissement
        $moyGeneraleRaw = Note::avg('valeur');
        $moyGenerale = $moyGeneraleRaw !== null ? round((float) $moyGeneraleRaw, 2) : null;

        // =====================================================
        // Taux de réussite RÉEL
        // =====================================================
        $totalBulletins = Bulletin::count();
        $bulletinsAdmis = Bulletin::where('moyenne_generale', '>=', 10)->count();
        $tauxReussite = $totalBulletins > 0 ? round(($bulletinsAdmis / $totalBulletins) * 100) : null;

        // =====================================================
        // Distribution des mentions (données RÉELLES)
        // =====================================================
        if ($totalBulletins > 0) {
            $tresBien = Bulletin::where('moyenne_generale', '>=', 16)->count();
            $bien = Bulletin::whereBetween('moyenne_generale', [14, 15.99])->count();
            $assez = Bulletin::whereBetween('moyenne_generale', [12, 13.99])->count();
            $passable = Bulletin::whereBetween('moyenne_generale', [10, 11.99])->count();
            $insuf = Bulletin::where('moyenne_generale', '<', 10)->count();
            $graphMentionsSeries = [$tresBien, $bien, $assez, $passable, $insuf];
        } else {
            $graphMentionsSeries = [0, 0, 0, 0, 0];
        }

        // =====================================================
        // Alertes IA — élèves avec moyenne < 10 (données RÉELLES)
        // =====================================================
        $alertesIA = Inscription::join('notes', 'notes.inscription_id', '=', 'inscriptions.id')
            ->join('eleves', 'inscriptions.eleve_id', '=', 'eleves.id')
            ->join('classes', 'inscriptions.classe_id', '=', 'classes.id')
            ->selectRaw('CONCAT(eleves.nom, " ", eleves.prenoms) as nom, classes.nom as classe, AVG(notes.valeur) as moy')
            ->where('inscriptions.statut', 'actif')
            ->groupBy('inscriptions.id', 'eleves.nom', 'eleves.prenoms', 'classes.nom')
            ->having('moy', '<', 10)
            ->orderBy('moy')
            ->limit(5)
            ->get()
            ->map(fn ($e) => [
                'nom' => $e->nom,
                'classe' => $e->classe,
                'chute' => round(10 - $e->moy, 1),
                'type' => $e->moy < 8 ? 'critique' : 'risque',
                'raison' => $e->moy < 8 ? 'Moyenne critique — intervention urgente' : 'Baisse de performance détectée',
            ])->toArray();

        // =====================================================
        // Graphique tendance (données RÉELLES)
        // =====================================================
        $tendance = $moyGenerale !== null ? array_fill(0, 10, $moyGenerale) : [];
        $objectif = $moyGenerale !== null ? array_fill(0, 10, 12) : [];

        return response()->json([
            'stats' => [
                'classes' => $classesCount,
                'eleves' => $elevesCount,
                'notes' => $notesCount,
                'annee' => $annee,
                'trimestreActif' => $trimNumero,
                'taux_reussite' => $tauxReussite,
                'moy_generale' => $moyGenerale,
            ],
            'graphMoyennesSeries' => count($tendance) > 0 ? [
                ['name' => 'Moyenne Générale',       'data' => $tendance],
                ['name' => 'Objectif Établissement', 'data' => $objectif],
            ] : [],
            'graphMentionsSeries' => $graphMentionsSeries,
            'graphSeriesSeries' => count($moyParNiveauData) > 0 ? [
                ['name' => 'Moy. par classe', 'data' => $moyParNiveauData],
            ] : [],
            'labelsNiveau' => $labelsNiveau,
            'alertesIA' => $alertesIA,
            'predictionsBEPC' => [],
        ]);
    }
}
