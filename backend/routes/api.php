<?php

use App\Enums\Role;
use App\Http\Controllers\AlerteController;
use App\Http\Controllers\AnalyseIaController;
use App\Http\Controllers\AnneeScolaireController;
use App\Http\Controllers\AnnonceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BulletinController;
use App\Http\Controllers\CahierTexteController;
use App\Http\Controllers\CalendrierScolaireController;
use App\Http\Controllers\ChariowCheckoutController;
use App\Http\Controllers\ChariowWebhookController;
use App\Http\Controllers\ClasseController;
use App\Http\Controllers\ClassementController;
use App\Http\Controllers\CompteEcoleController;
use App\Http\Controllers\ConduiteController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliberationController;
use App\Http\Controllers\DepenseController;
use App\Http\Controllers\EleveController;
use App\Http\Controllers\EmploiDuTempsController;
use App\Http\Controllers\EnseignantController;
use App\Http\Controllers\EspaceComptableController;
use App\Http\Controllers\EspaceParentController;
use App\Http\Controllers\EspaceProfController;
use App\Http\Controllers\EspaceProfEdtController;
use App\Http\Controllers\EtablissementController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\FraisController;
use App\Http\Controllers\IdentitePlateformeController;
use App\Http\Controllers\InscriptionEcoleController;
use App\Http\Controllers\JourFerieController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NiveauController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OffresController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\PassageClasseController;
use App\Http\Controllers\PeriodeNonCoursController;
use App\Http\Controllers\PlateformeController;
use App\Http\Controllers\PlateformeSmsController;
use App\Http\Controllers\ReabonnementController;
use App\Http\Controllers\SmsConfigController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TrimestreController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // --- Authentification ---
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

    // --- Réinitialisation du mot de passe (accès public, sans session) ---
    // Le code est envoyé par e-mail/SMS et se limite à 15 minutes de vie ;
    // le throttle empêche de bombarder une boîte ou un numéro.
    Route::post('auth/oubli-mdp', [AuthController::class, 'oubliMotDePasse'])->middleware('throttle:5,1');
    Route::post('auth/reinitialiser-mot-de-passe', [AuthController::class, 'reinitialiserMotDePasse'])->middleware('throttle:10,1');

    // --- Inscription d'une école (porte d'entrée commerciale) ---
    // Limite plus stricte que la connexion : la route est publique et crée des
    // comptes. Cinq par minute et par IP suffisent largement à un vrai directeur
    // qui se trompe de champ, et pas assez pour remplir la base de clients vides.
    Route::post('inscription-ecole', [InscriptionEcoleController::class, 'store'])->middleware('throttle:5,1');

    // --- Grille tarifaire publique ---
    // La page d'accueil montre les plans avant toute inscription. Les montants
    // viennent de l'énumération : une vitrine qui recopie les prix finit par
    // annoncer un tarif que la plateforme ne pratique plus.
    Route::get('offres', OffresController::class)->middleware('throttle:60,1');

    // --- Pulse Chariow (webhook de vente) ---
    // Route publique : Chariow poste sans session. Le contrôle repose sur la
    // signature HMAC du corps brut et l'idempotence par identifiant de
    // livraison, pas sur l'authentification. Le throttle borne un éventuel
    // bombardement de l'URL publique.
    Route::post('webhooks/chariow', [ChariowWebhookController::class, 'recevoir'])->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum', 'mot-de-passe-change', 'abonnement'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/profile', [AuthController::class, 'updateProfile'])->name('auth.profile');
        Route::post('auth/mot-de-passe', [AuthController::class, 'changerMotDePasse'])->name('auth.mot-de-passe');
        Route::post('auth/premiere-connexion', [AuthController::class, 'premiereConnexion'])->name('auth.premiere-connexion');

        // --- Espace parent / tuteur (enfants, bulletins, palmarès, scolarité, récap, alertes) ---
        Route::middleware('role:'.Role::Parent->value)->group(function (): void {
            Route::get('espace/enfants', [EspaceParentController::class, 'enfants']);
            Route::get('espace/enfants/{eleve}/bulletins', [EspaceParentController::class, 'bulletinsEnfant']);
            Route::get('espace/palmares', [EspaceParentController::class, 'palmares']);

            // Scolarité : uniquement en lecture. La famille paie à la
            // comptabilité de l'école, jamais depuis son compte.
            Route::get('espace/enfants/{eleve}/frais', [EspaceParentController::class, 'situationFinanciere']);

            // Récapitulatif annuel (JSON + PDF) et alertes IA de l'enfant
            Route::get('espace/enfants/{eleve}/recap', [EspaceParentController::class, 'recapEnfant']);
            Route::get('espace/enfants/{eleve}/recap/pdf', [EspaceParentController::class, 'recapEnfantPdf']);
            Route::get('espace/enfants/{eleve}/alertes', [EspaceParentController::class, 'alertesEnfant']);
        });

        // --- Espace plateforme (administration ColLyc) ---
        // Seul endroit où l'administration plateforme lit des données de plusieurs
        // écoles : uniquement des compteurs, jamais un nom, une note ou un relevé.
        Route::middleware('role:'.Role::SuperAdmin->value)->group(function (): void {
            Route::get('plateforme/indicateurs', [PlateformeController::class, 'indicateurs']);
            Route::get('plateforme/statistiques', [PlateformeController::class, 'statistiques']);
            Route::get('plateforme/abonnements', [PlateformeController::class, 'abonnements']);
            Route::get('plateforme/essais', [PlateformeController::class, 'essais']);
            Route::post('plateforme/etablissements/{etablissement}/relancer-essai', [PlateformeController::class, 'relancerEssai']);
            Route::get('plateforme/journal', [PlateformeController::class, 'journal']);
            Route::get('plateforme/etablissements', [PlateformeController::class, 'etablissements']);
            Route::post('plateforme/etablissements', [PlateformeController::class, 'creerEtablissement']);
            Route::get('plateforme/etablissements/{etablissement}', [PlateformeController::class, 'etablissement']);
            Route::patch('plateforme/etablissements/{etablissement}', [PlateformeController::class, 'mettreAJourAbonnement']);

            // Facturation des abonnements : encaissement manuel et reçu PDF.
            Route::get('plateforme/plans', [PlateformeController::class, 'plans']);
            Route::get('plateforme/paiements', [PlateformeController::class, 'paiementsAbonnement']);
            Route::post('plateforme/etablissements/{etablissement}/paiements', [PlateformeController::class, 'enregistrerPaiementAbonnement']);
            Route::get('plateforme/paiements/{paiement}/recu', [PlateformeController::class, 'recuAbonnement']);

            // Comptes d'administration de la plateforme (jamais les comptes d'école).
            Route::get('plateforme/utilisateurs', [PlateformeController::class, 'utilisateurs']);
            Route::post('plateforme/utilisateurs', [PlateformeController::class, 'creerUtilisateur']);
            Route::post('plateforme/utilisateurs/{user}/reinitialiser-mot-de-passe', [PlateformeController::class, 'reinitialiserMotDePasseUtilisateur']);
            Route::patch('plateforme/utilisateurs/{user}', [PlateformeController::class, 'basculerUtilisateur']);

            // Support : file des demandes des écoles.
            Route::get('plateforme/tickets', [PlateformeController::class, 'tickets']);
            Route::get('plateforme/tickets/{ticket}', [PlateformeController::class, 'ticket']);
            Route::post('plateforme/tickets/{ticket}/repondre', [PlateformeController::class, 'repondreTicket']);
            Route::patch('plateforme/tickets/{ticket}/statut', [PlateformeController::class, 'changerStatutTicket']);

            // Journal des connexions et des mouvements de crédits SMS.
            Route::get('plateforme/audit', [PlateformeController::class, 'audit']);

            // Réabonnement : contrôle des captures de virement et activation.
            Route::get('plateforme/reabonnements', [ReabonnementController::class, 'index']);
            Route::get('plateforme/reabonnements/{demande}/preuve', [ReabonnementController::class, 'preuve']);
            Route::get('plateforme/reabonnements/{demande}/conseil-devis', [ReabonnementController::class, 'conseilDevis']);
            Route::post('plateforme/reabonnements/{demande}/valider', [ReabonnementController::class, 'valider']);
            Route::post('plateforme/reabonnements/{demande}/rejeter', [ReabonnementController::class, 'rejeter']);

            // Comptes sur lesquels les écoles versent leur abonnement.
            Route::get('plateforme/depots', [ReabonnementController::class, 'depots']);
            Route::put('plateforme/depots', [ReabonnementController::class, 'modifierDepots']);

            // --- Crédits SMS : le versement est vérifié puis converti en SMS ---
            // Sans passerelle, quelqu'un doit regarder l'Orange Money avant de
            // créditer : c'est ici. Le crédit vise l'école du demandeur.
            Route::get('plateforme/sms/rechargements', [PlateformeSmsController::class, 'rechargements']);
            Route::post('plateforme/sms/rechargements/{rechargement}/activer', [PlateformeSmsController::class, 'activer']);
            Route::post('plateforme/sms/rechargements/{rechargement}/refuser', [PlateformeSmsController::class, 'refuser']);
            Route::get('plateforme/sms/soldes', [PlateformeSmsController::class, 'soldes']);
            Route::put('plateforme/sms/ecoles/{etablissement}/tarif', [PlateformeSmsController::class, 'mettreAJourTarif']);

            // Identité visuelle de ColLyc sur ses propres reçus (cachet, signature).
            Route::get('plateforme/identite', [IdentitePlateformeController::class, 'show']);
            Route::post('plateforme/identite/cachet', [IdentitePlateformeController::class, 'cachet']);
            Route::post('plateforme/identite/signature', [IdentitePlateformeController::class, 'signature']);
        });

        // --- Support côté école : ouvrir une demande et suivre sa réponse ---
        // Le réabonnement vit ici : même interlocuteur (ColLyc), mais pièce
        // obligatoire et promesse d'activation — c'est la porte de sortie
        // d'une école suspendue, aussi doit-elle rester ouverte pour elle.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
            Route::get('support/tickets', [SupportController::class, 'index']);
            Route::post('support/tickets', [SupportController::class, 'store']);
            Route::get('support/tickets/{ticket}', [SupportController::class, 'show']);
            Route::post('support/tickets/{ticket}/messages', [SupportController::class, 'repondre']);

            Route::get('support/depots', [ReabonnementController::class, 'depots']);
            Route::get('support/reabonnement/offres', [ReabonnementController::class, 'offres']);
            Route::get('support/reabonnement', [ReabonnementController::class, 'demandes']);
            Route::post('support/reabonnement', [ReabonnementController::class, 'stocker']);
            Route::get('support/reabonnement/{demande}/preuve', [ReabonnementController::class, 'preuve']);

            // Paiement en ligne (Chariow) : alternative au virement. Ouvre un
            // paiement et suit son aboutissement ; l'activation vient du Pulse.
            Route::get('support/paiement-en-ligne', [ChariowCheckoutController::class, 'index']);
            Route::post('support/paiement-en-ligne', [ChariowCheckoutController::class, 'ouvrir']);

            // Licence en cours : la clé que l'école présente et son état.
            Route::get('support/licence', [ChariowCheckoutController::class, 'licence']);
        });

        // --- Comptes d'administration de l'école (création du censeur) ---
        // Direction seule : créer un compte, c'est ouvrir la porte de
        // l'école. Les enseignants ont leur propre écran, les parents sont
        // créés avec l'élève.
        Route::middleware('role:'.Role::Directeur->value)->group(function (): void {
            Route::get('comptes-ecole', [CompteEcoleController::class, 'index']);
            Route::post('comptes-ecole', [CompteEcoleController::class, 'store']);
            Route::post('comptes-ecole/{user}/mot-de-passe', [CompteEcoleController::class, 'reinitialiserMotDePasse']);
            Route::patch('comptes-ecole/{user}', [CompteEcoleController::class, 'basculer']);
        });

        // --- Identité de l'établissement (logo, sigle, RCCM, INEPS, en-tête) ---
        // Paramétrage de la direction : ce sont les mentions qui engagent l'école
        // sur les documents qu'elle remet aux familles.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
            Route::get('etablissement', [EtablissementController::class, 'show']);
            Route::put('etablissement', [EtablissementController::class, 'update']);
            Route::post('etablissement/logo', [EtablissementController::class, 'logo']);
            Route::post('etablissement/cachet', [EtablissementController::class, 'cachet']);
            Route::post('etablissement/signature', [EtablissementController::class, 'signature']);

            // Reçus d'abonnement : la facturation vient de ColLyc, mais la
            // preuve de règlement appartient au client. Le filtre
            // `etablissement_id` est posé dans le contrôleur.
            Route::get('etablissement/paiements-abonnement', [EtablissementController::class, 'paiementsAbonnement']);
            Route::get('etablissement/paiements-abonnement/{paiement}/recu', [EtablissementController::class, 'recuAbonnement']);
        });

        // --- Dashboard ---
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware('donnees-scolaires');

        // Orchestrateur = configuration de pilotage (matieres, niveaux, coefficients) : direction only.
        Route::get('/orchestrateur', [ConfigurationController::class, 'orchestrateur'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value);

        // --- Annuaire eleves & classes : direction + enseignants (les parents ont /espace/*) ---
        // (archives avant la route {eleve} pour eviter la capture du segment)
        Route::get('eleves/archives', [EleveController::class, 'archives'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value);
        Route::get('eleves/export/excel', [EleveController::class, 'exporterExcel'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value);
        Route::get('eleves/export/pdf', [EleveController::class, 'exporterPdf'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value);
        // --- Analyse des performances / IA : fiche élève + vue de pilotage ---
        // (risques-ia avant la route {eleve} pour eviter la capture du segment)
        Route::get('eleves/risques-ia', [AnalyseIaController::class, 'risques'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value);
        Route::get('eleves/{eleve}/analyse-ia', [AnalyseIaController::class, 'analyser'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value);
        Route::apiResource('eleves', EleveController::class)->parameters(['eleves' => 'eleve'])->only(['index', 'show'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Comptable->value.','.Role::Enseignant->value);

        // Annuaire des classes : direction + enseignants (les parents passent par /espace/*).
        // Defense en profondeur : le filtrage par classe reste assure dans les controleurs.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Comptable->value.','.Role::Enseignant->value)->group(function (): void {
            Route::get('classes', [ClasseController::class, 'index']);
            Route::get('classes/{classe}', [ClasseController::class, 'show']);
            Route::get('classes/{classe}/programme', [ClasseController::class, 'programme']);
            Route::get('classes/{classe}/inscriptions', [ClasseController::class, 'inscriptions']);
        });

        // --- Référentiels ---
        Route::get('niveaux', [NiveauController::class, 'index']);
        Route::get('trimestres', [TrimestreController::class, 'index'])->middleware('donnees-scolaires');

        // Calendrier scolaire officiel (arrete interministeriel n°010) : lecture
        // reservee a la direction, comme la gestion des annees scolaires.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
            Route::get('calendrier-scolaire', [CalendrierScolaireController::class, 'index']);

            // Écritures du calendrier officiel : réservées à la direction.
            Route::post('calendrier-scolaire/jours-feries', [JourFerieController::class, 'store']);
            Route::put('calendrier-scolaire/jours-feries/{jourFerie}', [JourFerieController::class, 'update']);
            Route::delete('calendrier-scolaire/jours-feries/{jourFerie}', [JourFerieController::class, 'destroy']);

            Route::post('calendrier-scolaire/periodes-non-cours', [PeriodeNonCoursController::class, 'store']);
            Route::put('calendrier-scolaire/periodes-non-cours/{periodeNonCours}', [PeriodeNonCoursController::class, 'update']);
            Route::delete('calendrier-scolaire/periodes-non-cours/{periodeNonCours}', [PeriodeNonCoursController::class, 'destroy']);

            Route::post('trimestres', [TrimestreController::class, 'store']);
            Route::put('trimestres/{trimestre}', [TrimestreController::class, 'update']);
            Route::delete('trimestres/{trimestre}', [TrimestreController::class, 'destroy']);
        });

        // Etat d'une seule date : ouvert a l'enseignant pour que ses ecrans de
        // saisie (appel, notes, creneau) puissent afficher le motif d'un refus et
        // proposer la date de report. Aucune donnee de pilotage n'y est exposee.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value)->group(function (): void {
            Route::get('calendrier-scolaire/jour', [CalendrierScolaireController::class, 'jour']);
        });

        // --- Délibérations (jury) : réservées à la direction ---
        Route::get('classes/{classe}/deliberation', [DeliberationController::class, 'index'])
            ->middleware('role:'.Role::Directeur->value.','.Role::Censeur->value);

        // --- Scolarité / communication : lecture réservée à la direction et à la comptabilité ---
        // (le reçu d'un paiement reste accessible au parent concerné via le contrôleur)
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Comptable->value)->group(function (): void {
            Route::get('frais', [FraisController::class, 'index']);
            Route::get('paiements', [PaiementController::class, 'index']);
            Route::get('paiements/impayes', [PaiementController::class, 'impayes']);
            Route::get('communications', [MessageController::class, 'index']);
        });
        Route::get('paiements/{paiement}/recu', [PaiementController::class, 'recu'])->middleware('donnees-scolaires');

        // --- Messagerie interne (annonces) ---
        // La direction publie ; les enseignants et parents lisent. Le compteur
        // de non-lus alimente le rafraîchissement périodique du frontend.
        // `annonces/non-lues` doit précéder `annonces/{annonce}` (même nombre de
        // segments) pour ne pas être capturé comme un identifiant.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value.','.Role::Parent->value)->group(function (): void {
            Route::get('annonces', [AnnonceController::class, 'index']);
            Route::get('annonces/non-lues', [AnnonceController::class, 'nonLues']);
            Route::get('annonces/{annonce}', [AnnonceController::class, 'show']);
            Route::post('annonces/{annonce}/lue', [AnnonceController::class, 'marquerLue']);
        });

        // Écritures réservées à la direction.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
            Route::post('annonces', [AnnonceController::class, 'store']);
            Route::delete('annonces/{annonce}', [AnnonceController::class, 'destroy']);
        });

        // --- Crédits SMS : lecture pour l'école, demande pour la direction ---
        // Il n'y a plus d'achat en ligne : le directeur verse sur un compte
        // ColLyc, puis déclare son versement — la création de demande est donc
        // réservée à la direction, et le crédit appartient à la plateforme.
        Route::get('sms/configuration', [SmsConfigController::class, 'configuration'])->middleware('donnees-scolaires');
        Route::get('sms/rechargements', [SmsConfigController::class, 'listeRechargements'])->middleware('donnees-scolaires');

        // --- Écritures réservées à la direction ---
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
            // Le plafond d'abonnement ne porte que sur la création d'un élève :
            // radier, restaurer ou changer de classe doit rester possible, sinon
            // une école au plafond ne pourrait plus se corriger.
            Route::apiResource('eleves', EleveController::class)->parameters(['eleves' => 'eleve'])->only(['store'])
                ->middleware('plafond-scolarite');
            Route::apiResource('eleves', EleveController::class)->parameters(['eleves' => 'eleve'])->only(['update', 'destroy']);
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

            // --- Emploi du temps : la direction est l'unique auteur de la grille ---
            // Les enseignants la consultent via GET /espace-prof/emploi-du-temps.
            Route::get('classes/{classe}/emploi-du-temps', [EmploiDuTempsController::class, 'index']);
            Route::post('classes/{classe}/emploi-du-temps', [EmploiDuTempsController::class, 'store']);
            Route::post('classes/{classe}/emploi-du-temps/publier', [EmploiDuTempsController::class, 'publier']);
            Route::put('emploi-du-temps/{emploiDuTemps}', [EmploiDuTempsController::class, 'update']);
            Route::delete('emploi-du-temps/{emploiDuTemps}', [EmploiDuTempsController::class, 'destroy']);
            Route::post('frais', [FraisController::class, 'store']);
            Route::put('frais/{frais}', [FraisController::class, 'update']);
            Route::delete('frais/{frais}', [FraisController::class, 'destroy']);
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
            Route::post('promotions/cloturer', [PassageClasseController::class, 'cloturer']);

            // --- Alertes IA automatiques ---
            Route::get('alertes/configuration', [AlerteController::class, 'configuration']);
            Route::put('alertes/configuration', [AlerteController::class, 'mettreAJourConfiguration']);
            Route::get('alertes/historique', [AlerteController::class, 'historique']);
            Route::post('alertes/executer', [AlerteController::class, 'executer']);

            // --- Crédits SMS : configuration de l'école + déclaration de versement ---
            // Ni confirmation ni traitement ici : c'est la plateforme qui
            // vérifie le versement et crédite les SMS (routes /plateforme/sms).
            Route::put('sms/configuration', [SmsConfigController::class, 'mettreAJourConfiguration']);
            Route::post('sms/rechargements', [SmsConfigController::class, 'creerRechargement']);
        });

        // --- Caisse de l'école : direction et comptable ---
        // La direction garde la grille des frais ; le comptable encaisse et
        // tient les dépenses. Le censeur ne gère pas la caisse.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Comptable->value)->group(function (): void {
            Route::get('espace-comptable', EspaceComptableController::class);

            Route::get('depenses', [DepenseController::class, 'index']);
            Route::post('depenses', [DepenseController::class, 'store']);
            Route::delete('depenses/{depense}', [DepenseController::class, 'destroy']);
        });

        // Encaissements et relances : direction, censeur et comptable.
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Comptable->value)->group(function (): void {
            Route::post('paiements', [PaiementController::class, 'store']);
            Route::post('paiements/impayes/rappels', [PaiementController::class, 'rappelerImpayes']);
        });

        // --- Évaluations & notes (enseignants et direction) ---
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value)->group(function (): void {
            Route::get('espace-prof/apercu', [EspaceProfController::class, 'apercu']);
            Route::get('espace-prof/fiche-de-notes', [EspaceProfController::class, 'ficheDeNotes']);
            Route::get('espace-prof/emploi-du-temps', [EspaceProfEdtController::class, 'emploiDuTemps']);
            // Rattrapages (séances datées) : créés/modifiés/supprimés par l'enseignant,
            // uniquement sur ses propres cours. La direction est notifiée à la création.
            Route::post('espace-prof/emploi-du-temps/creneaux', [EspaceProfEdtController::class, 'ajouterCreneau']);
            Route::put('espace-prof/emploi-du-temps/creneaux/{emploiDuTemps}', [EspaceProfEdtController::class, 'modifierCreneau']);
            Route::delete('espace-prof/emploi-du-temps/creneaux/{emploiDuTemps}', [EspaceProfEdtController::class, 'supprimerCreneau']);
            Route::get('espace-prof/absences', [EspaceProfEdtController::class, 'absences']);
            Route::post('espace-prof/absences', [EspaceProfEdtController::class, 'enregistrerAbsence']);
            Route::post('espace-prof/absences/{absence}/justifier', [EspaceProfEdtController::class, 'justifierAbsence']);
            Route::get('espace-prof/seances', [CahierTexteController::class, 'seance']);
            Route::post('espace-prof/appels', [CahierTexteController::class, 'enregistrerAppel']);
            Route::post('espace-prof/cahier', [CahierTexteController::class, 'enregistrerCahier']);
            Route::get('classe-matieres/{classeMatiere}/evaluations', [EvaluationController::class, 'index']);
            Route::post('evaluations', [EvaluationController::class, 'store']);
            Route::post('evaluations/{evaluation}/notes', [NoteController::class, 'enregistrer']);
            Route::post('evaluations/{evaluation}/notes/import', [NoteController::class, 'importer']);

            // Validation direction : notes justifiées en attente (> +2 points)
            Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
                Route::get('notes/en-attente', [NoteController::class, 'enAttente']);
                Route::get('notes/justificatifs/{justificatif}', [NoteController::class, 'justificatif']);
                Route::post('notes/{note}/valider', [NoteController::class, 'valider']);
                Route::post('notes/{note}/rejeter', [NoteController::class, 'rejeter']);
            });

            Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value)->group(function (): void {
                Route::get('classes/{classe}/conduites', [ConduiteController::class, 'index']);
                Route::post('conduites', [ConduiteController::class, 'enregistrer']);
            });

            // Génération des bulletins : réservée à la direction (jamais aux enseignants).
            Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value)->group(function (): void {
                Route::post('bulletins/generer', [BulletinController::class, 'generer']);
            });
        });

        // Bulletins : direction/enseignants (tous) + parents (uniquement ceux de SES enfants,
        // vérifié dans le contrôleur). Route enregistrée une seule fois (même URI).
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value.','.Role::Parent->value)->group(function (): void {
            Route::get('bulletins/{bulletin}', [BulletinController::class, 'show']);
            Route::get('bulletins/{bulletin}/pdf', [BulletinController::class, 'pdf']);
        });

        // --- Notifications ---
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/non-lues', [NotificationController::class, 'nonLues']);
        Route::post('notifications/lues-toutes', [NotificationController::class, 'marquerToutesLues']);
        Route::post('notifications/{notification}/lue', [NotificationController::class, 'marquerLue']);

        // --- Classements & palmares ---
        // Annuaire de pilotage : direction + enseignants uniquement (les parents
        // conservent leur propre vue dediee GET /espace/palmares).
        Route::middleware('role:'.Role::Directeur->value.','.Role::Censeur->value.','.Role::Enseignant->value)->group(function (): void {
            Route::get('classes/{classe}/classement', [ClassementController::class, 'classement']);
            Route::get('classes/{classe}/palmares', [ClassementController::class, 'palmares']);
            Route::get('tableau-honneur', [ClassementController::class, 'tableauHonneur']);
            Route::get('classes/{classe}/attestations/premier-de-classe', [ClassementController::class, 'attestationPremierDeClasse']);
            Route::get('classes/{classe}/attestations/premier-de-cycle', [ClassementController::class, 'attestationPremierDeCycle']);
        });
    });
});
