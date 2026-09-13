<?php

use App\Enums\Role;
use App\Http\Controllers\AlerteController;
use App\Http\Controllers\AnneeScolaireController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BulletinController;
use App\Http\Controllers\ClasseController;
use App\Http\Controllers\ClassementController;
use App\Http\Controllers\ConduiteController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliberationController;
use App\Http\Controllers\EleveController;
use App\Http\Controllers\EnseignantController;
use App\Http\Controllers\EspaceParentController;
use App\Http\Controllers\EspaceProfController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\FraisController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NiveauController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\PassageClasseController;
use App\Http\Controllers\SmsConfigController;
use App\Http\Controllers\TrimestreController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // --- Authentification ---
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/profile', [AuthController::class, 'updateProfile']);
        Route::post('auth/mot-de-passe', [AuthController::class, 'changerMotDePasse']);
        Route::post('auth/premiere-connexion', [AuthController::class, 'premiereConnexion']);

        // --- Espace parent / tuteur (enfants, bulletins, palmarès, scolarité, récap, alertes) ---
        Route::middleware('role:'.Role::Parent->value)->group(function (): void {
            Route::get('espace/enfants', [EspaceParentController::class, 'enfants']);
            Route::get('espace/enfants/{eleve}/bulletins', [EspaceParentController::class, 'bulletinsEnfant']);
            Route::get('espace/palmares', [EspaceParentController::class, 'palmares']);

            // Scolarité & paiements en ligne (validés ensuite par la direction)
            Route::get('espace/enfants/{eleve}/frais', [EspaceParentController::class, 'situationFinanciere']);
            Route::post('espace/enfants/{eleve}/payer', [EspaceParentController::class, 'payerEnLigne']);

            // Récapitulatif annuel (JSON + PDF) et alertes IA de l'enfant
            Route::get('espace/enfants/{eleve}/recap', [EspaceParentController::class, 'recapEnfant']);
            Route::get('espace/enfants/{eleve}/recap/pdf', [EspaceParentController::class, 'recapEnfantPdf']);
            Route::get('espace/enfants/{eleve}/alertes', [EspaceParentController::class, 'alertesEnfant']);
        });

        // --- Dashboard ---
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/orchestrateur', [ConfigurationController::class, 'orchestrateur']);

        // --- Élèves & classes : lecture pour tous les authentifiés ---
        // (archives avant la route {eleve} pour éviter la capture du segment)
        Route::get('eleves/archives', [EleveController::class, 'archives'])
            ->middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value);
        Route::get('eleves/export/excel', [EleveController::class, 'exporterExcel'])
            ->middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value);
        Route::get('eleves/export/pdf', [EleveController::class, 'exporterPdf'])
            ->middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value);
        Route::apiResource('eleves', EleveController::class)->parameters(['eleves' => 'eleve'])->only(['index', 'show']);
        Route::get('classes', [ClasseController::class, 'index']);
        Route::get('classes/{classe}', [ClasseController::class, 'show']);
        Route::get('classes/{classe}/programme', [ClasseController::class, 'programme']);
        Route::get('classes/{classe}/inscriptions', [ClasseController::class, 'inscriptions']);

        // --- Référentiels ---
        Route::get('niveaux', [NiveauController::class, 'index']);
        Route::get('trimestres', [TrimestreController::class, 'index']);

        // --- Délibérations (jury) : réservées à la direction ---
        Route::get('classes/{classe}/deliberation', [DeliberationController::class, 'index'])
            ->middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value);

        // --- Scolarité / communication : lecture réservée à la direction ---
        // (le reçu d'un paiement reste accessible au parent concerné via le contrôleur)
        Route::middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
            Route::get('frais', [FraisController::class, 'index']);
            Route::get('paiements', [PaiementController::class, 'index']);
            Route::get('paiements/impayes', [PaiementController::class, 'impayes']);
            Route::get('communications', [MessageController::class, 'index']);
        });
        Route::get('paiements/{paiement}/recu', [PaiementController::class, 'recu']);

        // --- Rechargement SMS : tout utilisateur connecté peut payer ---
        Route::get('sms/configuration', [SmsConfigController::class, 'configuration']);
        Route::get('sms/rechargements', [SmsConfigController::class, 'listeRechargements']);
        Route::post('sms/rechargements', [SmsConfigController::class, 'creerRechargement']);

        // --- Écritures réservées à la direction ---
        Route::middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
            Route::apiResource('eleves', EleveController::class)->parameters(['eleves' => 'eleve'])->only(['store', 'update', 'destroy']);
            Route::delete('eleves/{eleve}/definitif', [EleveController::class, 'supprimerDefinitivement']);
            Route::post('eleves/{eleve}/restaurer', [EleveController::class, 'restaurer']);
            Route::post('eleves/{eleve}/changer-classe', [EleveController::class, 'changerClasse']);
            Route::post('classes', [ClasseController::class, 'store']);
            Route::put('classes/{classe}', [ClasseController::class, 'update']);
            Route::delete('classes/{classe}', [ClasseController::class, 'destroy']);

            // --- Affectation des enseignants aux classes ---
            Route::get('enseignants', [EnseignantController::class, 'index']);
            Route::get('enseignants/diplomes', [EnseignantController::class, 'diplomes']);
            Route::post('enseignants', [EnseignantController::class, 'store']);
            Route::put('enseignants/{enseignant}', [EnseignantController::class, 'update']);
            Route::post('classes/{classe}/enseignants', [EnseignantController::class, 'affecterMatiere']);
            Route::post('classes/{classe}/professeur-principal', [EnseignantController::class, 'affecterProfesseurPrincipal']);
            Route::post('classes/{classe}/affectations-enseignants', [EnseignantController::class, 'affecterEnseignants']);
            Route::post('frais', [FraisController::class, 'store']);
            Route::delete('frais/{frais}', [FraisController::class, 'destroy']);
            Route::post('paiements', [PaiementController::class, 'store']);
            Route::post('paiements/{paiement}/confirmer', [PaiementController::class, 'confirmer']);
            Route::post('communications/envoyer', [MessageController::class, 'envoyer']);
            Route::post('orchestrateur/matieres', [ConfigurationController::class, 'creerMatiere']);
            Route::delete('matieres/{matiere}', [ConfigurationController::class, 'supprimerMatiere']);
            Route::post('orchestrateur/niveaux/{niveau}/matieres', [ConfigurationController::class, 'ajouterMatiereNiveau']);
            Route::put('orchestrateur/niveaux/{niveau}/matieres/{matiere}', [ConfigurationController::class, 'mettreAJourMatiereNiveau']);
            Route::delete('orchestrateur/niveaux/{niveau}/matieres/{matiere}', [ConfigurationController::class, 'retirerMatiereNiveau']);
            Route::post('annees-scolaires', [AnneeScolaireController::class, 'store']);
            Route::put('annees-scolaires/{annee}', [AnneeScolaireController::class, 'update']);

            // --- Passage automatique en classe supérieure (fin d'année) ---
            Route::post('promotions/executer', [PassageClasseController::class, 'executer']);

            // --- Alertes IA automatiques ---
            Route::get('alertes/configuration', [AlerteController::class, 'configuration']);
            Route::put('alertes/configuration', [AlerteController::class, 'mettreAJourConfiguration']);
            Route::get('alertes/historique', [AlerteController::class, 'historique']);
            Route::post('alertes/executer', [AlerteController::class, 'executer']);

            // --- Configuration SMS (fournisseur, prix FCFA, passerelle de paiement) ---
            Route::put('sms/configuration', [SmsConfigController::class, 'mettreAJourConfiguration']);
            Route::post('sms/rechargements/{rechargement}/confirmer', [SmsConfigController::class, 'confirmerPaiement']);
            Route::post('sms/rechargements/{rechargement}/traiter', [SmsConfigController::class, 'traiterRechargement']);
        });

        // --- Évaluations & notes (enseignants et direction) ---
        Route::middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value)->group(function (): void {
            Route::get('espace-prof/apercu', [EspaceProfController::class, 'apercu']);
            Route::get('espace-prof/fiche-de-notes', [EspaceProfController::class, 'ficheDeNotes']);
            Route::get('classe-matieres/{classeMatiere}/evaluations', [EvaluationController::class, 'index']);
            Route::post('evaluations', [EvaluationController::class, 'store']);
            Route::post('evaluations/{evaluation}/notes', [NoteController::class, 'enregistrer']);
            Route::post('evaluations/{evaluation}/notes/import', [NoteController::class, 'importer']);

            // Validation direction : notes justifiées en attente (> +2 points)
            Route::middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
                Route::get('notes/en-attente', [NoteController::class, 'enAttente']);
                Route::post('notes/{note}/valider', [NoteController::class, 'valider']);
                Route::post('notes/{note}/rejeter', [NoteController::class, 'rejeter']);
            });

            Route::middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value)->group(function (): void {
                Route::get('classes/{classe}/conduites', [ConduiteController::class, 'index']);
                Route::post('conduites', [ConduiteController::class, 'enregistrer']);
            });

            // Génération des bulletins : réservée à la direction (jamais aux enseignants).
            Route::middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
                Route::post('bulletins/generer', [BulletinController::class, 'generer']);
            });
        });

        // Bulletins : direction/enseignants (tous) + parents (uniquement ceux de SES enfants,
        // vérifié dans le contrôleur). Route enregistrée une seule fois (même URI).
        Route::middleware('role:'.Role::SuperAdmin->value.','.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value.','.Role::Parent->value)->group(function (): void {
            Route::get('bulletins/{bulletin}', [BulletinController::class, 'show']);
            Route::get('bulletins/{bulletin}/pdf', [BulletinController::class, 'pdf']);
        });

        // --- Notifications ---
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/non-lues', [NotificationController::class, 'nonLues']);
        Route::post('notifications/lues-toutes', [NotificationController::class, 'marquerToutesLues']);
        Route::post('notifications/{notification}/lue', [NotificationController::class, 'marquerLue']);

        // --- Classements & palmarès ---
        Route::get('classes/{classe}/classement', [ClassementController::class, 'classement']);
        Route::get('classes/{classe}/palmares', [ClassementController::class, 'palmares']);
        Route::get('tableau-honneur', [ClassementController::class, 'tableauHonneur']);
    });

    // --- Webhook FedaPay / CinetPay (public, sans authentification) ---
    Route::post('sms/rechargements/notify', [SmsConfigController::class, 'notifierPaiement']);
});
