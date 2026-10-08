<?php

namespace App\Http\Controllers;

use App\Enums\PeriodeFacturation;
use App\Enums\PlanColLyc;
use App\Enums\Role;
use App\Enums\StatutEtablissement;
use App\Enums\StatutTicket;
use App\Enums\TypeEtablissement;
use App\Enums\TypeEvenementAudit;
use App\Http\Resources\TicketSupportResource;
use App\Models\AnneeScolaire;
use App\Models\AuditLog;
use App\Models\ChangementAbonnement;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Etablissement;
use App\Models\IdentitePlateforme;
use App\Models\PaiementAbonnement;
use App\Models\TicketSupport;
use App\Models\User;
use App\Services\AuditService;
use App\Services\FacturationAbonnement;
use App\Services\NotificationService;
use App\Services\OnboardingEcole;
use App\Services\PdfService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pilotage de la flotte pour l'administration plateforme.
 *
 * Ce que l'administration plateforme voit d'un client, c'est ce qu'un client
 * accepterait de montrer à un hébergeur : combien d'élèves, combien de classes,
 * quelle année est active. Ni nom, ni note, ni relevé, ni facture nominative.
 *
 * Les compteurs sont lus sans le filtre d'établissement. C'est le seul endroit du
 * code où l'on veut délibérément toutes les écoles à la fois, et c'est aussi
 * pourquoi rien d'autre n'y est toléré : la moindre colonne nominative glissée
 * dans ce contrôleur transformerait le tableau de bord interne en annuaire
 * inter-collèges.
 */
final class PlateformeController extends Controller
{
    public function __construct(
        private readonly PdfService $pdf,
        private readonly FacturationAbonnement $facturation,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
        private readonly OnboardingEcole $onboarding,
    ) {}

    /**
     * Compteurs par établissement, sans aucune donnée nominative.
     */
    public function etablissements(): JsonResponse
    {
        $etablissements = Etablissement::query()
            ->orderBy('nom')
            ->get()
            ->map(fn (Etablissement $etablissement): array => $this->identite($etablissement) + $this->indicateursDe($etablissement))
            ->values();

        return response()->json([
            'data' => $etablissements,
            'meta' => ['total' => $etablissements->count()],
        ]);
    }

    /**
     * Création manuelle d'une école par l'administration plateforme.
     *
     * La vitrine sert l'inscription en libre-service ; ici, le super
     * administrateur ouvre une école pour un client qu'il a convaincu par
     * téléphone, ou pour un établissement recréé après une erreur de saisie.
     * Le parcours est le même que l'auto-inscription — même établissement,
     * même année scolaire, même essai — mais le mot de passe du directeur est
     * posé comme provisoire : ce n'est pas lui qui a choisi son accès.
     */
    public function creerEtablissement(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TypeEtablissement::class)],
            'ville' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],

            // Comme pour la vitrine, le rôle n'est jamais choisi par le client :
            // le directeur de l'école créée reste un directeur d'école.
            'directeur_nom' => ['required', 'string', 'max:255'],
            'directeur_email' => ['required', 'email', 'string', 'max:255', Rule::unique('users', 'email')],
            'directeur_telephone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            $resultat = $this->onboarding->demarrer($donnees);
        } catch (\Throwable $erreur) {
            report($erreur);

            throw ValidationException::withMessages([
                'email' => $erreur instanceof UniqueConstraintViolationException
                    ? 'Un compte utilise déjà cette adresse.'
                    : 'Création impossible pour le moment. Réessayez dans quelques instants.',
            ]);
        }

        $etablissement = $resultat['etablissement'];
        $directeur = $resultat['utilisateur'];

        // Un mot de passe saisi par un tiers est provisoire : le directeur doit
        // le changer à sa première connexion, comme tout compte créé d'ailleurs.
        $directeur->doit_changer_mot_de_passe = true;
        $directeur->save();

        $this->audit->etablissementCree(
            (int) $etablissement->id,
            $request->user(),
            'École créée manuellement : '.$etablissement->nom.' ('.$etablissement->code.'), directeur '.$directeur->name.'.',
        );

        return response()->json([
            'data' => $this->identite($etablissement) + [
                'annee_scolaire' => $resultat['annee']->libelle,
                'directeur' => [
                    'nom' => $directeur->name,
                    'email' => $directeur->email,
                ],
            ],
            'message' => sprintf(
                'École créée. Code établissement %s.',
                $etablissement->code,
            ),
        ], 201);
    }

    /**
     * Totaux de la flotte, répartitions et base de facturation.
     *
     * Les répartitions et la courbe de croissance sont calculées ici, en PHP,
     * à partir de la même collection : la flotte tient en mémoire, et une
     * requête agrégée par graphique multiplierait les allers-retours sans rien
     * gagner. Le jour où la flotte sera plus grosse que la mémoire, c'est ce
     * choix qu'il faudra revoir, pas la forme de la réponse.
     */
    public function indicateurs(): JsonResponse
    {
        $etablissements = Etablissement::query()->get();
        $parEtablissement = $etablissements
            ->map(fn (Etablissement $etablissement): array => $this->indicateursDe($etablissement));

        return response()->json([
            'data' => [
                'etablissements' => $parEtablissement->count(),
                'eleves_actifs' => $parEtablissement->sum('eleves_actifs'),
                'classes' => $parEtablissement->sum('classes'),
                'enseignants' => $parEtablissement->sum('enseignants'),
                'mrr_fcfa' => $this->mrr($etablissements),
                'repartition' => $this->repartitionParType($parEtablissement),
                'repartition_plan' => $this->repartitionPlan($etablissements),
                'repartition_statut' => $this->repartitionStatut($etablissements),
                'croissance' => $this->croissance($etablissements),

                // Le volume de facturation se déduit d'un compteur d'élèves, pas
                // d'une liste d'élèves : c'est tout l'intérêt de l'agrégat.
                'base_facturation' => $parEtablissement
                    ->sortByDesc('eleves_actifs')
                    ->take(10)
                    ->values()
                    ->map(fn (array $indicateurs, int $rang): array => [
                        'rang' => $rang + 1,
                        'etablissement_id' => $indicateurs['etablissement_id'],
                        'eleves_actifs' => $indicateurs['eleves_actifs'],
                    ]),
            ],
        ]);
    }

    /**
     * Vue détaillée pour la page Statistiques : totaux, répartitions et courbe
     * de croissance sur douze mois, plus le taux de conversion essai → client.
     */
    public function statistiques(): JsonResponse
    {
        $etablissements = Etablissement::query()->get();
        $parEtablissement = $etablissements
            ->map(fn (Etablissement $etablissement): array => $this->indicateursDe($etablissement));

        $total = $etablissements->count();
        $actifs = $etablissements->where('statut', StatutEtablissement::Actif)->count();
        $enAttente = $etablissements->where('statut', StatutEtablissement::EnAttente)->count();

        return response()->json([
            'data' => [
                'totaux' => [
                    'etablissements' => $total,
                    'eleves_actifs' => $parEtablissement->sum('eleves_actifs'),
                    'classes' => $parEtablissement->sum('classes'),
                    'enseignants' => $parEtablissement->sum('enseignants'),
                    'mrr_fcfa' => $this->mrr($etablissements),
                    'arr_fcfa' => $this->mrr($etablissements) * 12,
                ],
                'repartition_type' => $this->repartitionParType($parEtablissement),
                'repartition_plan' => $this->repartitionPlan($etablissements),
                'repartition_statut' => $this->repartitionStatut($etablissements),
                'croissance' => $this->croissance($etablissements, 12),
                'conversion' => [
                    'actifs' => $actifs,
                    'en_attente' => $enAttente,
                    'taux' => $total > 0 ? (int) round(($actifs / $total) * 100) : 0,
                ],
            ],
        ]);
    }

    /**
     * Base de facturation détaillée : revenu par plan et écoles à relancer.
     *
     * Le MRR ne compte que les établissements réellement actifs : une école
     * bloquée pour impayé gonfle le parc mais pas le chiffre d'affaires, et
     * additionner les deux ferait croire à une croissance qui n'existe pas.
     */
    public function abonnements(): JsonResponse
    {
        $etablissements = Etablissement::query()->get();

        $parPlan = array_values(array_map(
            function (PlanColLyc $plan) use ($etablissements): array {
                $groupe = $etablissements->where('plan', $plan);
                $actifs = $groupe->where('statut', StatutEtablissement::Actif)->count();
                $prix = $plan->prixMensuelFcfa();

                return [
                    'plan' => $plan->value,
                    'libelle' => $plan->label(),
                    'etablissements' => $groupe->count(),
                    'eleves_actifs' => $groupe->sum(fn (Etablissement $e): int => $e->elevesActifs()),
                    'prix_mensuel_fcfa' => $prix,
                    'revenus_mensuels_fcfa' => $actifs * ($prix ?? 0),
                ];
            },
            PlanColLyc::cases(),
        ));

        $mrr = array_sum(array_column($parPlan, 'revenus_mensuels_fcfa'));

        $aRelancer = $etablissements
            ->filter(fn (Etablissement $e): bool => in_array($e->statut, [StatutEtablissement::Bloque, StatutEtablissement::Suspendu], true)
                || ($e->statut === StatutEtablissement::EnAttente && $e->essaiExpire())
                || ($e->essaiEnCours() && $e->joursEssaiRestants() <= 7))
            ->map(fn (Etablissement $e): array => $this->identite($e) + [
                'eleves_actifs' => $e->elevesActifs(),
                'jours_essai_restants' => $e->joursEssaiRestants(),
                'essai_expire' => $e->essaiExpire(),
            ])
            ->sortBy('jours_essai_restants')
            ->values();

        return response()->json([
            'data' => [
                'mrr_fcfa' => $mrr,
                'arr_fcfa' => $mrr * 12,
                'par_plan' => $parPlan,
                'a_relancer' => $aRelancer,
            ],
        ]);
    }

    /**
     * Suivi des essais : en cours, fin prochaine, terminés sans conversion, et
     * écoles ayant atteint le plafond de leur plan.
     */
    public function essais(): JsonResponse
    {
        $etablissements = Etablissement::query()->get();

        $formatter = fn (Collection $groupe) => $groupe
            ->map(fn (Etablissement $e): array => $this->identite($e) + [
                'eleves_actifs' => $e->elevesActifs(),
                'plafond_eleves' => $e->limiteScolarite(),
                'places_restantes' => $e->placesRestantes(),
                'essai_jusqua' => $e->essai_jusqua?->toDateString(),
                'jours_essai_restants' => $e->joursEssaiRestants(),
            ])
            ->sortBy('jours_essai_restants')
            ->values();

        return response()->json([
            'data' => [
                'en_cours' => $formatter($etablissements->filter(
                    fn (Etablissement $e): bool => $e->essaiEnCours() && $e->joursEssaiRestants() > 7,
                )),
                'expirant_bientot' => $formatter($etablissements->filter(
                    fn (Etablissement $e): bool => $e->essaiEnCours() && $e->joursEssaiRestants() <= 7,
                )),
                'expires' => $formatter($etablissements->filter(
                    fn (Etablissement $e): bool => $e->essaiExpire() && $e->statut === StatutEtablissement::EnAttente,
                )),
                'plafond_atteint' => $formatter($etablissements->filter(
                    fn (Etablissement $e): bool => $e->aAtteintSonPlafond(),
                )),
            ],
        ]);
    }

    /**
     * Relance manuelle d'une école en fin d'essai ou jamais convertie.
     *
     * La relance prévient la direction par cloche et e-mail, avec la date de
     * fin de l'essai : c'est le même canal que le rappel automatique réglé
     * par le planificateur, mais déclenché à la demande au guichet des
     * essais. Rien ne change dans l'abonnement — une relance n'est pas une
     * prolongation — mais l'action reste tracée au journal.
     */
    public function relancerEssai(Request $request, Etablissement $etablissement): JsonResponse
    {
        $dateFin = $etablissement->essai_jusqua;

        $titre = 'Votre essai ColLyc se termine : souscrivez pour continuer';
        $message = $dateFin !== null
            ? sprintf('L\'essai de %s se termine le %s. Sans abonnement, l\'accès passe en lecture seule à cette date. Pensez à souscrire dès maintenant.', $etablissement->nom, $dateFin->format('d/m/Y'))
            : sprintf('L\'essai de %s est terminé. Souscrivez au plan de votre choix pour reprendre les saisies.', $etablissement->nom);

        $this->notifications->notifierDirectionDeLEtablissement(
            $etablissement->id,
            $titre,
            $message,
            icone: 'mail',
            type: 'abonnement',
        );

        $this->audit->essaiRelance(
            $etablissement->id,
            $request->user(),
            'Relance d\'essai adressée à la direction — fin le '.$dateFin?->format('d/m/Y').'.',
        );

        return response()->json([
            'data' => [
                'essai_jusqua' => $dateFin?->toDateString(),
                'essai_expire' => $etablissement->essaiExpire(),
                'jours_essai_restants' => $etablissement->joursEssaiRestants(),
            ],
            'message' => 'Relance envoyée à la direction de l\'école.',
        ]);
    }

    /**
     * Journal global des décisions d'abonnement, tous établissements confondus.
     *
     * C'est le seul écran plateforme qui montre un nom d'école, et c'est
     * légitime : ces décisions ont été prises par ColLyc, pas par l'école.
     */
    public function journal(Request $request): JsonResponse
    {
        $parPage = min(max((int) $request->integer('par_page', 25), 1), 100);

        $page = ChangementAbonnement::query()
            ->with(['etablissement:id,nom,code', 'auteur:id,name'])
            ->latest('id')
            ->paginate($parPage);

        return response()->json([
            'data' => $page->getCollection()
                ->map(fn (ChangementAbonnement $changement): array => [
                    'id' => $changement->id,
                    'date' => $changement->created_at?->toDateTimeString(),
                    'etablissement' => [
                        'id' => $changement->etablissement?->id,
                        'nom' => $changement->etablissement?->nom,
                        'code' => $changement->etablissement?->code,
                    ],
                    'statut_avant' => $changement->statut_avant->value,
                    'statut_apres' => $changement->statut_apres->value,
                    'plan_avant' => $changement->plan_avant->value,
                    'plan_apres' => $changement->plan_apres->value,
                    'motif' => $changement->motif,
                    'auteur' => $changement->auteur?->name,
                ])
                ->values(),
            'meta' => [
                'page' => $page->currentPage(),
                'par_page' => $page->perPage(),
                'total' => $page->total(),
                'derniere_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * Journal des connexions aux comptes et des mouvements de crédits SMS.
     *
     * Le pendant du journal d'abonnement : pas de données scolaires, juste la
     * réponse à « qui a fait quoi, quand, depuis quelle adresse ».
     */
    public function audit(Request $request): JsonResponse
    {
        $categorie = $request->string('categorie')->toString() ?: null;
        $parPage = min(max((int) $request->integer('par_page', 25), 1), 100);

        $categories = ['connexions', 'sms', 'abonnement', 'paiements', 'comptes', 'tickets'];

        $page = AuditLog::query()
            ->with(['etablissement:id,nom,code', 'utilisateur:id,name,email'])
            ->when(
                $categorie !== null && in_array($categorie, $categories, true),
                fn ($q) => $q->whereIn('code', array_values(array_filter(
                    array_map(
                        fn (TypeEvenementAudit $type): ?string => $type->categorie() === $categorie ? $type->value : null,
                        TypeEvenementAudit::cases(),
                    ),
                ))),
            )
            ->latest('id')
            ->paginate($parPage);

        return response()->json([
            'data' => $page->getCollection()
                ->map(fn (AuditLog $ligne): array => [
                    'id' => $ligne->id,
                    'code' => $ligne->code,
                    'code_libelle' => TypeEvenementAudit::tryFrom($ligne->code)?->label() ?? $ligne->code,
                    'categorie' => TypeEvenementAudit::tryFrom($ligne->code)?->categorie() ?? 'autre',
                    'date' => $ligne->created_at?->toDateTimeString(),
                    'etablissement' => [
                        'id' => $ligne->etablissement?->id,
                        'nom' => $ligne->etablissement?->nom,
                        'code' => $ligne->etablissement?->code,
                    ],
                    'utilisateur' => $ligne->utilisateur?->name,
                    'email' => $ligne->email ?? $ligne->utilisateur?->email,
                    'detail' => $ligne->detail,
                    'ip' => $ligne->ip,
                ])
                ->values(),
            'meta' => [
                'page' => $page->currentPage(),
                'par_page' => $page->perPage(),
                'total' => $page->total(),
                'derniere_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * Comptes d'administration de la plateforme.
     *
     * Seuls les super administrateurs apparaissent : ce sont les seuls comptes
     * qui n'appartiennent à aucune école. Les comptes scolaires ne se gèrent
     * pas depuis ici — une école recrute son personnel elle-même.
     */
    public function utilisateurs(): JsonResponse
    {
        $comptes = User::query()
            ->where('role', Role::SuperAdmin)
            ->orderBy('name')
            ->get()
            ->map(fn (User $utilisateur): array => $this->compteRessource($utilisateur))
            ->values();

        return response()->json([
            'data' => $comptes,
            'meta' => ['total' => $comptes->count()],
        ]);
    }

    /**
     * Crée un compte d'administration plateforme.
     *
     * Le mot de passe est imposé comme provisoire : le nouveau compte devra le
     * changer à sa première connexion. Un mot de passe créé par un tiers et
     * jamais renouvelé est le premier maillon d'une compromission.
     */
    public function creerUtilisateur(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $compte = User::query()->create([
            'name' => $donnees['name'],
            'email' => mb_strtolower($donnees['email']),
            'password' => $donnees['password'],
            'role' => Role::SuperAdmin,
            'etablissement_id' => null,
            'doit_changer_mot_de_passe' => true,
        ]);

        $this->audit->comptePlateformeCree(
            $request->user(),
            'Compte plateforme créé pour '.$compte->name.' ('.$compte->email.').',
        );

        return response()->json([
            'data' => $this->compteRessource($compte),
            'message' => 'Compte plateforme créé. Le mot de passe devra être changé à la première connexion.',
        ], 201);
    }

    /**
     * Désactive ou réactive un compte plateforme.
     *
     * On ne supprime pas : le compte peut avoir signé des changements
     * d'abonnement dont il faut conserver l'attribution. On interdit aussi de
     * se désactiver soi-même, faute de quoi le dernier administrateur pourrait
     * se fermer la porte et laisser la plateforme sans pilote.
     */
    public function basculerUtilisateur(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()?->id === (int) $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas désactiver votre propre compte.',
                'code' => 'auto_desactivation_interdite',
            ], 422);
        }

        if (! $user->estAdminPlateforme()) {
            return response()->json(['message' => 'Compte hors périmètre.'], 404);
        }

        $user->desactive_le = $user->desactive_le === null ? now() : null;
        $user->save();

        $this->audit->comptePlateformeBascule(
            $request->user(),
            ($user->desactive_le === null ? 'Compte réactivé' : 'Compte désactivé').' : '.$user->name.' ('.$user->email.').',
        );

        return response()->json([
            'data' => $this->compteRessource($user),
            'message' => $user->desactive_le === null ? 'Compte réactivé.' : 'Compte désactivé.',
        ]);
    }

    /**
     * Émet un mot de passe provisoire pour un compte plateforme.
     *
     * Même règle que pour les comptes d'école : le mot de passe dicté par un
     * tiers est provisoire et devra être changé à la prochaine connexion. Se
     * réinitialiser soi-même est interdit, faute de quoi le dernier
     * administrateur pourrait se verrouiller avec un mot de passe qu'il ne
     * pourra plus changer.
     */
    public function reinitialiserMotDePasseUtilisateur(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()?->id === (int) $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas réinitialiser le mot de passe de votre propre compte.',
                'code' => 'auto_reinitialisation_interdite',
            ], 422);
        }

        if (! $user->estAdminPlateforme()) {
            return response()->json(['message' => 'Compte hors périmètre.'], 404);
        }

        $donnees = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user->password = $donnees['password'];
        $user->doit_changer_mot_de_passe = true;
        $user->save();

        $this->audit->comptePlateformeMotDePasse(
            $request->user(),
            'Mot de passe provisoire émis pour '.$user->name.' ('.$user->email.').',
        );

        return response()->json([
            'data' => $this->compteRessource($user),
            'message' => 'Mot de passe provisoire émis. Il devra être changé à la première connexion.',
        ]);
    }

    /**
     * File des demandes de support, toutes écoles confondues.
     */
    public function tickets(Request $request): JsonResponse
    {
        $statut = $request->string('statut')->toString();

        $tickets = TicketSupport::query()
            ->with(['etablissement:id,nom,code', 'auteur:id,name', 'repondeur:id,name'])
            ->when(
                in_array($statut, array_column(StatutTicket::cases(), 'value'), true),
                fn ($q) => $q->where('statut', $statut),
            )
            ->latest('id')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => TicketSupportResource::collection($tickets),
            'meta' => ['total' => $tickets->count()],
        ]);
    }

    /**
     * Fiche d'un ticket et son fil de discussion, côté plateforme.
     */
    public function ticket(TicketSupport $ticket): JsonResponse
    {
        return response()->json([
            'data' => new TicketSupportResource($ticket->load([
                'etablissement:id,nom,code',
                'auteur:id,name',
                'repondeur:id,name',
                'messages.auteur:id,name',
            ])),
        ]);
    }

    /**
     * Répond à un ticket et, sauf indication contraire, le marque résolu.
     */
    public function repondreTicket(Request $request, TicketSupport $ticket): JsonResponse
    {
        $donnees = $request->validate([
            'reponse' => ['required', 'string', 'max:5000'],
            'statut' => ['sometimes', 'required', Rule::enum(StatutTicket::class)],
        ]);

        $ticket->messages()->create([
            'auteur_id' => $request->user()?->id,
            'role_auteur' => 'plateforme',
            'contenu' => $donnees['reponse'],
        ]);

        $ticket->reponse = $donnees['reponse'];
        $ticket->reponse_auteur_id = $request->user()?->id;
        $ticket->repondu_le = now();
        $ticket->statut = isset($donnees['statut'])
            ? StatutTicket::from($donnees['statut'])
            : StatutTicket::Resolu;
        $ticket->save();

        $this->audit->ticketReponse(
            (int) $ticket->etablissement_id,
            $request->user(),
            'Réponse apportée au ticket « '.mb_substr($ticket->sujet, 0, 80).' ».',
        );

        return response()->json([
            'data' => new TicketSupportResource($ticket->fresh([
                'etablissement:id,nom,code',
                'auteur:id,name',
                'repondeur:id,name',
                'messages.auteur:id,name',
            ])),
        ]);
    }

    /**
     * Change le statut d'un ticket sans y répondre (prise en charge, fermeture).
     */
    public function changerStatutTicket(Request $request, TicketSupport $ticket): JsonResponse
    {
        $donnees = $request->validate([
            'statut' => ['required', Rule::enum(StatutTicket::class)],
        ]);

        $ticket->statut = StatutTicket::from($donnees['statut']);
        $ticket->save();

        $this->audit->ticketStatut(
            (int) $ticket->etablissement_id,
            $request->user(),
            'Ticket « '.mb_substr($ticket->sujet, 0, 80).' » passé en '.$ticket->statut->label().'.',
        );

        return response()->json([
            'data' => new TicketSupportResource($ticket->fresh([
                'etablissement:id,nom,code',
                'auteur:id,name',
                'repondeur:id,name',
                'messages.auteur:id,name',
            ])),
        ]);
    }

    /**
     * Fiche d'un compte plateforme, jamais son empreinte de mot de passe.
     *
     * @return array{id: int, nom: string, email: string, role: string, role_libelle: string, desactive_le: ?string, cree_le: ?string}
     */
    private function compteRessource(User $utilisateur): array
    {
        return [
            'id' => $utilisateur->id,
            'nom' => $utilisateur->name,
            'email' => $utilisateur->email,
            'role' => $utilisateur->role->value,
            'role_libelle' => $utilisateur->role->label(),
            'desactive_le' => $utilisateur->desactive_le?->toDateTimeString(),
            'cree_le' => $utilisateur->created_at?->toDateString(),
        ];
    }

    /**
     * Fiche de pilotage d'un établissement : ses compteurs, jamais son contenu,
     * et ses coordonnées de relance (téléphone, e-mail). Sans contact, la fiche
     * serve une école, mais ne s'en sert pas pour la joindre.
     */
    public function etablissement(Etablissement $etablissement): JsonResponse
    {
        return response()->json([
            'data' => $this->identite($etablissement) + $this->indicateursDe($etablissement) + $this->contact($etablissement),
            'abonnement' => $etablissement->resumeAbonnement(),
            'paiements' => $this->paiementsDe($etablissement),
        ]);
    }

    /**
     * Change le statut d'abonnement et le plan d'un établissement.
     *
     * Les transitions sont vérifiées une par une plutôt que déduites : sans
     * cette règle, un établissement bloqué pourrait repartir en attente et se
     * servir un nouvel essai, et un nettoyage de base de données ferait perdre
     * le fil des impayés.
     *
     * On ne touche qu'aux colonnes d'abonnement. Le reste du dossier d'un
     * client ne se modifie pas depuis le pilotage : une école ne se réécrit
     * pas depuis l'extérieur.
     */
    public function mettreAJourAbonnement(Request $request, Etablissement $etablissement): JsonResponse
    {
        $donnees = $request->validate([
            'statut' => ['sometimes', 'required', Rule::enum(StatutEtablissement::class)],
            'plan' => ['sometimes', 'required', Rule::enum(PlanColLyc::class)],
            'essai_jusqua' => ['sometimes', 'nullable', 'date', 'after:today'],

            // Un motif est obligatoire pour toute restriction : il reste dans
            // l'historique et sert à répondre à l'école qui conteste.
            'motif' => ['required_with:statut', 'nullable', 'string', 'max:500'],
        ]);

        $statut = isset($donnees['statut']) ? StatutEtablissement::from($donnees['statut']) : null;

        // Renvoyer le statut inchangé n'est pas une transition : c'est le
        // formulaire de pilotage qui se recharge avec les valeurs affichées.
        // Le refuser enverrait un 422 sur un simple « enregistrer », alors que
        // la demande ne demande rien.
        $statutChange = $statut !== null && $statut !== $etablissement->statut;

        if ($statutChange && ! $etablissement->statut->transitionAutorisee($statut)) {
            return response()->json([
                'message' => sprintf(
                    'Passage de « %s » à « %s » impossible. Transitions autorisées : %s.',
                    $etablissement->statut->label(),
                    $statut->label(),
                    implode(', ', array_map(
                        fn (StatutEtablissement $possible): string => $possible->label(),
                        $etablissement->statut->transitionsPossibles(),
                    )),
                ),
                'code' => 'transition_interdite',
                'transitions_possibles' => array_map(
                    fn (StatutEtablissement $possible): string => $possible->value,
                    $etablissement->statut->transitionsPossibles(),
                ),
            ], 422);
        }

        // L'état précédent est lu par les accesseurs, qui appliquent les casts :
        // `only()` renverrait des chaînes brutes et l'historique mélangerait
        // deux représentations du même statut.
        $statutAvant = $etablissement->statut;
        $planAvant = $etablissement->plan;
        $essaiAvant = $etablissement->essai_jusqua;

        $etablissement->fill(array_intersect_key($donnees, array_flip(['statut', 'plan', 'essai_jusqua'])));
        $etablissement->save();

        $changement = new ChangementAbonnement([
            'statut_avant' => $statutAvant->value,
            'statut_apres' => $etablissement->statut->value,
            'plan_avant' => $planAvant->value,
            'plan_apres' => $etablissement->plan->value,
            'essai_jusqua_avant' => $essaiAvant,
            'essai_jusqua_apres' => $etablissement->essai_jusqua,
            'motif' => $donnees['motif'] ?? null,
        ]);
        $changement->etablissement_id = $etablissement->id;
        $changement->auteur_id = $request->user()?->id;

        // Une demande qui ne change rien ne mérite pas d'entrer dans
        // l'historique : un journal plein de lignes identiques finit par ne
        // plus rien prouver.
        if ($changement->aChangeQuelqueChose()) {
            $changement->save();
        }

        return response()->json([
            'data' => $this->identite($etablissement) + $this->indicateursDe($etablissement),
            'abonnement' => $etablissement->resumeAbonnement(),
            'historique' => $this->historique($etablissement),
            'paiements' => $this->paiementsDe($etablissement),
        ]);
    }

    /**
     * Encaissements d'abonnement, du plus récent au plus ancien.
     *
     * Filtrable par établissement : la fiche d'une école affiche son historique,
     * la vue Facturation montre la flotte entière. Aucune donnée d'élève n'y
     * entre, seulement des faits commerciaux — plan, montant, période, reçu.
     */
    public function paiementsAbonnement(Request $request): JsonResponse
    {
        $etablissementId = $request->integer('etablissement_id') ?: null;

        $paiements = PaiementAbonnement::query()
            ->with(['etablissement:id,nom,code', 'enregistrePar:id,name'])
            ->when($etablissementId !== null, fn ($requete) => $requete->where('etablissement_id', $etablissementId))
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (PaiementAbonnement $paiement): array => $this->paiementRessource($paiement))
            ->values();

        return response()->json([
            'data' => $paiements,
            'meta' => ['total' => $paiements->count()],
        ]);
    }

    /**
     * Grille tarifaire exposée à la console de pilotage.
     *
     * La console a besoin des prix pour proposer un montant d'encaissement sans
     * recopier les tarifs : le jour où un prix change, seul l'enum bouge.
     */
    public function plans(): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn (PlanColLyc $plan): array => $plan->offre(), PlanColLyc::cases()),
        ]);
    }

    /**
     * Enregistre un encaissement d'abonnement et active l'établissement.
     *
     * Payer, c'est activer : laisser le statut à « en attente » après un
     * encaissement obligerait l'administrateur à une seconde action, et c'est
     * exactement le genre d'étape qu'on oublie. Le plan payé devient le plan de
     * l'école, et la couverture est repoussée d'autant.
     *
     * Une école déjà couverte est facturée par prolongation : la période
     * suivante démarre au lendemain de la couverture en cours. Deux
     * encaissements ne peuvent donc jamais couvrir les mêmes jours, et le
     * renouvellement peut se faire avant l'échéance sans rien facturer deux
     * fois.
     *
     * Le montant est déduit du plan et de la période ; il reste corrigeable
     * pour honorer un tarif négocié, et c'est le montant corrigé qui figure sur
     * le reçu : la preuve de paiement dit ce qui a été encaissé, pas le tarif
     * affiché. La référence, elle, est produite par le système : personne ne
     * recopie de numéro de transaction à la main.
     */
    public function enregistrerPaiementAbonnement(Request $request, Etablissement $etablissement): JsonResponse
    {
        $donnees = $request->validate([
            'periode' => ['required', Rule::enum(PeriodeFacturation::class)],
            'plan' => ['sometimes', 'required', Rule::enum(PlanColLyc::class)],
            'montant_fcfa' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'date_paiement' => ['sometimes', 'required', 'date'],
            'mode_paiement' => ['sometimes', 'required', 'string', 'max:30'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $plan = isset($donnees['plan']) ? PlanColLyc::from($donnees['plan']) : $etablissement->plan;
        $periode = PeriodeFacturation::from($donnees['periode']);
        $datePaiement = isset($donnees['date_paiement'])
            ? Carbon::parse($donnees['date_paiement'])
            : Carbon::now();

        $montant = ($donnees['montant_fcfa'] ?? null) !== null
            ? (int) $donnees['montant_fcfa']
            : $periode->montantCatalogue($plan);

        // Un plan au tarif négocié n'a pas de montant catalogue : sans saisie
        // explicite, aucun reçu ne peut être honnête. On refuse plutôt que
        // d'inventer un prix.
        if ($montant === null) {
            return response()->json([
                'message' => 'Ce plan n\'a pas de tarif affiché : précisez le montant encaissé.',
                'code' => 'montant_requis',
            ], 422);
        }

        $paiement = $this->facturation->enregistrer(
            etablissement: $etablissement,
            plan: $plan,
            periode: $periode,
            datePaiement: $datePaiement,
            montant: $montant,
            modePaiement: $donnees['mode_paiement'] ?? 'especes',
            reference: $donnees['reference'] ?? null,
            note: $donnees['note'] ?? null,
            auteurId: $request->user()?->id,
        );

        return response()->json([
            'data' => $this->paiementRessource($paiement->load('enregistrePar:id,name')),
            'abonnement' => $etablissement->fresh()->resumeAbonnement(),
            'historique' => $this->historique($etablissement),
            'paiements' => $this->paiementsDe($etablissement),
            'message' => 'Paiement enregistré. Reçu '.$paiement->recu_numero.'.',
        ], 201);
    }

    /**
     * Reçu d'abonnement en PDF : la preuve de paiement remise à l'école.
     *
     * Le document ne porte aucune donnée scolaire — identité ColLyc, identité
     * commerciale de l'école et lignes de facturation — donc l'administration
     * plateforme peut le produire sans franchir la frontière des données.
     */
    public function recuAbonnement(PaiementAbonnement $paiement): Response
    {
        $paiement->loadMissing(['etablissement', 'enregistrePar']);

        return $this->pdf->depuisVue(
            view('plateforme.recu-abonnement', [
                'paiement' => $paiement,
                'etablissement' => $paiement->etablissement,
                'identite' => IdentitePlateforme::courant(),
            ]),
            'recu-abonnement-'.($paiement->recu_numero ?? $paiement->id).'.pdf',
        );
    }

    /**
     * Historique d'encaissement d'une école, pour sa fiche de pilotage.
     *
     * @return list<array<string, mixed>>
     */
    private function paiementsDe(Etablissement $etablissement): array
    {
        return $etablissement->paiementsAbonnement()
            ->with('enregistrePar:id,name')
            ->limit(50)
            ->get()
            ->map(fn (PaiementAbonnement $paiement): array => $this->paiementRessource($paiement))
            ->all();
    }

    /**
     * Fiche d'un encaissement, prête pour la console.
     *
     * Le nom de l'école n'est joint que s'il a déjà été chargé : dans la fiche
     * d'une école c'est une évidence, dans la vue Facturation c'est la ligne qui
     * dit de qui l'on parle. Le charger à la demande créerait une requête par
     * reçu.
     *
     * @return array<string, mixed>
     */
    private function paiementRessource(PaiementAbonnement $paiement): array
    {
        return [
            'id' => $paiement->id,
            'etablissement' => $paiement->relationLoaded('etablissement') ? [
                'id' => $paiement->etablissement?->id,
                'nom' => $paiement->etablissement?->nom,
                'code' => $paiement->etablissement?->code,
            ] : null,
            'plan' => $paiement->plan->value,
            'plan_libelle' => $paiement->plan->label(),
            'periode' => $paiement->periode->value,
            'periode_libelle' => $paiement->periode->label(),
            'montant_fcfa' => $paiement->montant_fcfa,
            'date_paiement' => $paiement->date_paiement?->toDateString(),
            'periode_debut' => $paiement->periode_debut?->toDateString(),
            'periode_fin' => $paiement->periode_fin?->toDateString(),
            'mode_paiement' => $paiement->mode_paiement,
            'reference' => $paiement->reference,
            'recu_numero' => $paiement->recu_numero,
            'note' => $paiement->note,
            'enregistre_par' => $paiement->enregistrePar?->name,
        ];
    }

    /**
     * Dernières décisions d'abonnement prises sur cette école.
     *
     * Le nom de l'auteur vient de ColLyc, pas de l'école : c'est le compte
     * interne qui a cliqué. Aucune donnée d'élève n'entre ici.
     *
     * @return list<array<string, mixed>>
     */
    private function historique(Etablissement $etablissement): array
    {
        return $etablissement->changementsAbonnement()
            ->with('auteur:id,name')
            ->limit(20)
            ->get()
            ->map(fn (ChangementAbonnement $changement): array => [
                'date' => $changement->created_at?->toDateTimeString(),
                'statut_avant' => $changement->statut_avant->value,
                'statut_apres' => $changement->statut_apres->value,
                'plan_avant' => $changement->plan_avant->value,
                'plan_apres' => $changement->plan_apres->value,
                'motif' => $changement->motif,
                'auteur' => $changement->auteur?->name,
            ])
            ->all();
    }

    /**
     * Coordonnées de l'établissement, sans compteurs.
     *
     * Le statut d'abonnement et le plan ne sont pas des données personnelles :
     * ce sont des faits commerciaux, et sans eux le tableau de bord de la
     * flotte ne peut pas servir à relancer un impayé.
     *
     * @return array{id: int, code: string, nom: string, type: ?string, type_libelle: ?string, ville: ?string, adresse: ?string, statut: string, statut_libelle: string, plan: string, plan_libelle: string, essai_jusqua: ?string, abonnement_jusqua: ?string}
     */
    private function identite(Etablissement $etablissement): array
    {
        return [
            'id' => $etablissement->id,
            'code' => $etablissement->code,
            'nom' => $etablissement->nom,
            'type' => $etablissement->type?->value,
            'type_libelle' => $etablissement->type?->value,
            'ville' => $etablissement->ville,
            'adresse' => $etablissement->adresse,
            'statut' => $etablissement->statut->value,
            'statut_libelle' => $etablissement->statut->label(),
            'plan' => $etablissement->plan->value,
            'plan_libelle' => $etablissement->plan->label(),
            'essai_jusqua' => $etablissement->essai_jusqua?->toDateString(),
            'abonnement_jusqua' => $etablissement->abonnement_jusqua?->toDateString(),
        ];
    }

    /**
     * Coordonnées de l'établissement pour la fiche de pilotage.
     *
     * Volontairement absent de la liste agrégée : une page qui déroule toute
     * la flotte ne doit pas se reconstituer en annuaire d'écoles. La fiche,
     * elle, sert la relance d'un impayé ou la réponse à une contestation : le
     * contact y est la raison d'être.
     *
     * @return array{telephone: ?string, email: ?string}
     */
    private function contact(Etablissement $etablissement): array
    {
        return [
            'telephone' => $etablissement->telephone,
            'email' => $etablissement->email,
        ];
    }

    /**
     * Compteurs d'un établissement.
     *
     * Le décompte des élèves est celui du modèle : c'est lui qui applique le
     * plafond d'abonnement et forme la base de facturation. Deux requêtes
     * concurrentes pour compter la même chose finiraient par afficher un
     * plafond franchi d'un élève.
     *
     * @return array{etablissement_id: int, type: ?string, annee_active: ?string, eleves: int, eleves_actifs: int, classes: int, enseignants: int}
     */
    private function indicateursDe(Etablissement $etablissement): array
    {
        $anneeActive = AnneeScolaire::query()
            ->where('etablissement_id', $etablissement->id)
            ->where('active', true)
            ->first();

        return [
            'etablissement_id' => $etablissement->id,
            'type' => $etablissement->type?->value,
            'annee_active' => $anneeActive?->libelle,
            'eleves' => Eleve::query()->where('etablissement_id', $etablissement->id)->count(),
            'eleves_actifs' => $etablissement->elevesActifs(),
            'classes' => Classe::query()->where('etablissement_id', $etablissement->id)->count(),
            'enseignants' => Enseignant::query()->where('etablissement_id', $etablissement->id)->count(),
        ];
    }

    /**
     * @param  Collection<int, array{type: ?string}>  $parEtablissement
     * @return list<array{type: string, etablissements: int}>
     */
    private function repartitionParType(Collection $parEtablissement): array
    {
        return array_map(
            fn (TypeEtablissement $type): array => [
                'type' => $type->value,
                'etablissements' => $parEtablissement->where('type', $type->value)->count(),
            ],
            TypeEtablissement::cases(),
        );
    }

    /**
     * MRR estimé : seuls les établissements actifs paient, et les plans sans
     * tarif affiché (sur mesure) sont comptés pour zéro plutôt que d'inventer
     * un montant négocié.
     *
     * @param  Collection<int, Etablissement>  $etablissements
     */
    private function mrr(Collection $etablissements): int
    {
        return (int) $etablissements
            ->where('statut', StatutEtablissement::Actif)
            ->sum(fn (Etablissement $e): int => $e->plan->prixMensuelFcfa() ?? 0);
    }

    /**
     * @param  Collection<int, Etablissement>  $etablissements
     * @return list<array{plan: string, libelle: string, etablissements: int}>
     */
    private function repartitionPlan(Collection $etablissements): array
    {
        return array_map(
            fn (PlanColLyc $plan): array => [
                'plan' => $plan->value,
                'libelle' => $plan->label(),
                'etablissements' => $etablissements->where('plan', $plan)->count(),
            ],
            PlanColLyc::cases(),
        );
    }

    /**
     * @param  Collection<int, Etablissement>  $etablissements
     * @return list<array{statut: string, libelle: string, etablissements: int}>
     */
    private function repartitionStatut(Collection $etablissements): array
    {
        return array_map(
            fn (StatutEtablissement $statut): array => [
                'statut' => $statut->value,
                'libelle' => $statut->label(),
                'etablissements' => $etablissements->where('statut', $statut)->count(),
            ],
            StatutEtablissement::cases(),
        );
    }

    /**
     * Croissance de la flotte sur les derniers mois.
     *
     * Deux séries pour un même graphique : `nouveaux` (les écoles arrivées
     * dans le mois) et `total` (le parc cumulé). L'une raconte l'acquisition,
     * l'autre la taille réelle de la base, et les confondre ferait passer un
     * mois sans recrutement pour une baisse du parc.
     *
     * @param  Collection<int, Etablissement>  $etablissements
     * @return list<array{mois: string, libelle: string, nouveaux: int, total: int}>
     */
    private function croissance(Collection $etablissements, int $mois = 12): array
    {
        $debut = now()->startOfMonth()->subMonths($mois - 1);
        $abreviations = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

        $nouveauxParMois = $etablissements
            ->filter(fn (Etablissement $e): bool => $e->created_at !== null && $e->created_at->greaterThanOrEqualTo($debut))
            ->groupBy(fn (Etablissement $e): string => $e->created_at->format('Y-m'))
            ->map->count();

        // Parc déjà constitué avant la fenêtre : sans lui, la courbe cumulée
        // partirait de zéro et laisserait croire à une flotte qui vient de naître.
        $cumul = $etablissements
            ->filter(fn (Etablissement $e): bool => $e->created_at !== null && $e->created_at->lessThan($debut))
            ->count();

        $serie = [];
        for ($i = 0; $i < $mois; $i++) {
            $date = (clone $debut)->addMonths($i);
            $cle = $date->format('Y-m');
            $nouveaux = (int) ($nouveauxParMois[$cle] ?? 0);
            $cumul += $nouveaux;

            $serie[] = [
                'mois' => $cle,
                'libelle' => $abreviations[$date->month - 1].' '.$date->format('y'),
                'nouveaux' => $nouveaux,
                'total' => $cumul,
            ];
        }

        return $serie;
    }
}
