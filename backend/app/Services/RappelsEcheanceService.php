<?php

namespace App\Services;

use App\Enums\StatutInscription;
use App\Models\AlerteEnvoyee;
use App\Models\Eleve;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Message;
use App\Models\Paiement;
use App\Models\RappelEcheance;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Rappels d'échéances de frais : J-7, J-1 puis le jour même.
 *
 * Le ciblage est le point du dispositif : seuls les tuteurs dont l'élève n'a pas
 * soldé le frais reçoivent quelque chose. Un parent qui a payé n'est jamais
 * dérangé, quel que soit le nombre de rappels programmés pour le frais.
 *
 * À chaque passage, la direction de l'école est prévenue en une notification du
 * nombre de familles encore en retard : le rappel dit au parent « vous devez
 * régler », le récap dit à la direction « qui avez-vous encore à relancer ».
 */
final class RappelsEcheanceService
{
    /** Jours restants avant l'échéance, indexés par le code unique du rappel. */
    public const array DELAIS = [7 => 'j7', 1 => 'j1', 0 => 'j0'];

    /** Code du rappel déclenché à la main par la direction, hors calendrier. */
    public const string Manuel = 'manuel';

    public function __construct(
        private readonly SmsService $sms,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Envoie les rappels échus à la date donnée et prévient les directions.
     *
     * @return array{dues: int, traitees: int, deja_faites: int}
     */
    public function rappeler(CarbonInterface $date): array
    {
        $dues = 0;
        $traitees = 0;
        $dejaFaites = 0;
        $resumesParEcole = [];

        foreach (self::DELAIS as $joursRestants => $delai) {
            $echeance = $date->copy()->addDays($joursRestants);

            $fraisEchus = Frais::query()
                ->whereDate('echeance', $echeance)
                ->get();

            foreach ($fraisEchus as $frais) {
                $etablissementId = $frais->anneeScolaire?->etablissement_id;
                $debiteurs = $this->debiteurs($frais);

                foreach ($debiteurs as $element) {
                    $dues++;
                    $this->rappelerEleve($frais, $element['eleve'], $element['restant'], $delai, $echeance)
                        ? $traitees++
                        : $dejaFaites++;
                }

                if ($debiteurs->isNotEmpty() && $etablissementId !== null) {
                    $resumesParEcole[$etablissementId][] = [
                        'libelle' => $frais->libelle,
                        'nb' => $debiteurs->count(),
                    ];
                }
            }
        }

        $this->informerLesDirections($date, $resumesParEcole);

        return ['dues' => $dues, 'traitees' => $traitees, 'deja_faites' => $dejaFaites];
    }

    /**
     * Rappel manuel : la direction relance immédiatement les familles encore en
     * retard de l'année — toutes, ou une seule si $eleveId est fourni.
     *
     * Indépendant du calendrier J-7/J-1/J : l'automatique couvre le rappel, le
     * manuel couvre le cas particulier (une famille qu'on veut joindre tout de
     * suite, après un entretien par exemple). L'anticipation des doublons est
     * la même que pour l'automatique : `'manuel'` est un code de rappel à part,
     * une même famille n'est relancée manuellement qu'une fois.
     *
     * @return array{envoyes: int, familles: int}
     */
    public function rappelerImpayes(int $anneeScolaireId, ?int $eleveId = null): array
    {
        $envoyes = 0;
        $familles = [];

        $frais = Frais::query()->where('annee_scolaire_id', $anneeScolaireId)->get();

        foreach ($frais as $unFrais) {
            $debiteurs = $this->debiteurs($unFrais);

            if ($eleveId !== null) {
                $debiteurs = $debiteurs
                    ->filter(fn (array $element): bool => $element['eleve']->id === $eleveId)
                    ->values();
            }

            foreach ($debiteurs as $element) {
                $familles[$element['eleve']->id] = true;
                if ($this->rappelerEleveManuel($unFrais, $element['eleve'], $element['restant'])) {
                    $envoyes++;
                }
            }
        }

        return ['envoyes' => $envoyes, 'familles' => count($familles)];
    }

    /**
     * Élèves de l'année du frais dont le solde restant est strictement positif.
     *
     * @return Collection<int, array{eleve: Eleve, restant: int}>
     */
    private function debiteurs(Frais $frais): Collection
    {
        $eleves = Inscription::query()
            ->where('annee_scolaire_id', $frais->annee_scolaire_id)
            ->where('statut', StatutInscription::Actif)
            ->with('eleve')
            ->get()
            ->map(fn (Inscription $inscription): ?Eleve => $inscription->eleve)
            ->filter()
            ->unique('id')
            ->values();

        if ($eleves->isEmpty()) {
            return collect();
        }

        $payes = Paiement::query()
            ->where('frais_id', $frais->id)
            ->whereIn('eleve_id', $eleves->pluck('id'))
            ->whereIn('statut', ['paye', 'en_attente'])
            ->get()
            ->groupBy('eleve_id')
            ->map(fn (Collection $lignes): int => (int) $lignes->sum('montant'));

        return $eleves
            ->map(fn (Eleve $eleve): ?array => [
                'eleve' => $eleve,
                'restant' => max(0, (int) $frais->montant - (int) ($payes[$eleve->id] ?? 0)),
            ])
            ->filter(fn (array $element): bool => $element['restant'] > 0)
            ->values();
    }

    private function rappelerEleve(
        Frais $frais,
        Eleve $eleve,
        int $restant,
        string $delai,
        CarbonInterface $echeance,
    ): bool {
        $date = $echeance->format('d/m/Y');
        $moment = match ($delai) {
            'j7' => "dans 7 jours, le $date",
            'j1' => "demain, le $date",
            default => "aujourd'hui, le $date",
        };

        return $this->expedier(
            $frais,
            $eleve,
            $delai,
            "Échéance {$frais->libelle}",
            "Rappel ColLyc : {$frais->libelle} ({$restant} F dus) pour ".trim(($eleve->prenoms ?? '').' '.$eleve->nom)." arrive $moment. Merci de régler auprès de l'école.",
            "E{$frais->id}-{$delai}",
            "Échéance du $date — $restant F dus",
            ['frais_id' => $frais->id, 'montant_du' => $restant, 'echeance' => $date],
        );
    }

    private function rappelerEleveManuel(Frais $frais, Eleve $eleve, int $restant): bool
    {
        return $this->expedier(
            $frais,
            $eleve,
            self::Manuel,
            "Rappel {$frais->libelle}",
            "Rappel ColLyc : la direction vous relance pour {$frais->libelle} ({$restant} F dus) au nom de ".trim(($eleve->prenoms ?? '').' '.$eleve->nom).". Merci de régler auprès de l'école.",
            "E{$frais->id}-".self::Manuel,
            "Relance de la direction — $restant F dus",
            ['frais_id' => $frais->id, 'montant_du' => $restant],
        );
    }

    /**
     * Trace unique + SMS + notification parent : ce que partagent l'automatique
     * et le manuel. La trace est posée avant l'envoi : SmsService avale ses
     * erreurs et NotificationService catch ses échecs, mais si l'une des deux
     * lâche, le rappel ne repart pas en boucle le lendemain.
     *
     * @param  array<string, string|int>  $details
     */
    private function expedier(
        Frais $frais,
        Eleve $eleve,
        string $delai,
        string $titre,
        string $contenu,
        string $periode,
        string $detail,
        array $details,
    ): bool {
        $dejaPasse = RappelEcheance::query()
            ->where('frais_id', $frais->id)
            ->where('eleve_id', $eleve->id)
            ->where('delai', $delai)
            ->exists();

        if ($dejaPasse) {
            return false;
        }

        $nom = trim(($eleve->prenoms ?? '').' '.$eleve->nom);
        $telephone = filled($eleve->tuteur_telephone)
            ? SmsService::normaliserTelephone((string) $eleve->tuteur_telephone)
            : null;

        $rappel = RappelEcheance::query()->create([
            'frais_id' => $frais->id,
            'eleve_id' => $eleve->id,
            'delai' => $delai,
            'canal' => 'sms',
            'statut' => 'en_cours',
            'destinataire' => $telephone,
        ]);

        if ($telephone === null) {
            // Aucun numéro à joindre : le compte parent reste notifié dans
            // l'application, et le rappel n'est pas relancé à chaque exécution.
            $rappel->update(['statut' => 'sans_contact']);
        } else {
            $envoye = $this->sms->envoyer($telephone, $contenu, $eleve->etablissement_id);
            $rappel->update(['statut' => $envoye ? 'envoye' : 'erreur']);

            $message = Message::query()->create([
                'canal' => 'sms',
                'sujet' => $titre,
                'contenu' => $contenu,
                'statut' => $envoye ? 'envoye' : 'erreur',
                'destinataires_count' => 1,
                'destinataires' => [[
                    'nom' => $nom,
                    'tuteur' => $eleve->tuteur_nom ?? 'Tuteur',
                    'email' => $eleve->tuteur_email,
                    'telephone' => $telephone,
                ]],
            ]);

            AlerteEnvoyee::query()->create([
                'eleve_id' => $eleve->id,
                'type' => 'echeance_frais',
                'canal' => 'sms',
                // Clé courte : la colonne fait 20 caractères et porte un index
                // unique (eleve_id, type, periode).
                'periode' => $periode,
                'message_id' => $message->id,
                'detail' => $detail,
                'destinataire' => $telephone,
            ]);
        }

        // Le compte parent, lui, reçoit la notification dans l'application,
        // même sans numéro de téléphone à appeler.
        $this->notifications->notifierParents(
            collect([$eleve]),
            $titre,
            $contenu,
            'file-text',
            'alerte',
            $details,
        );

        return true;
    }

    /**
     * Un récap par école et par passage : la direction suit l'encaisseur sans
     * recevoir un message par famille — le parent, lui, a déjà le sien.
     *
     * @param  array<int, list<array{libelle: string, nb: int}>>  $resumesParEcole
     */
    private function informerLesDirections(CarbonInterface $date, array $resumesParEcole): void
    {
        foreach ($resumesParEcole as $etablissementId => $resumes) {
            $lignes = collect($resumes)
                ->map(fn (array $resume): string => "{$resume['libelle']} : {$resume['nb']} famille(s) restent à régler")
                ->implode(' · ');

            $this->notifications->notifierDirectionDeLEtablissement(
                (int) $etablissementId,
                'Échéances de frais',
                "Rappels envoyés le {$date->format('d/m/Y')} — {$lignes}. Suivez les familles dans Scolarité, onglet Impayés.",
                'file-text',
                'alerte',
                ['date' => $date->toDateString()],
            );
        }
    }
}
