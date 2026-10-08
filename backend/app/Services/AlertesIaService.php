<?php

namespace App\Services;

use App\Enums\StatutInscription;
use App\Mail\MessageMail;
use App\Models\Absence;
use App\Models\AlerteEnvoyee;
use App\Models\AnneeScolaire;
use App\Models\Conduite;
use App\Models\ConfigAlerte;
use App\Models\Inscription;
use App\Models\Message;
use App\Models\Trimestre;
use Illuminate\Support\Facades\Mail;

final class AlertesIaService
{
    public function __construct(private readonly SmsService $sms) {}

    /** @return array{detectees: int, envoyees: int, ignorees: int} */
    public function analyser(bool $forcer = false): array
    {
        $config = ConfigAlerte::configuration();
        if (! $forcer && ! $config->actif) {
            return ['detectees' => 0, 'envoyees' => 0, 'ignorees' => 0];
        }

        $annee = AnneeScolaire::query()->where('active', true)->first()
            ?? AnneeScolaire::query()->orderByDesc('id')->first();
        if ($annee === null) {
            return ['detectees' => 0, 'envoyees' => 0, 'ignorees' => 0];
        }

        $trimestre = Trimestre::query()
            ->where('annee_scolaire_id', $annee->id)
            ->orderByDesc('actif')
            ->orderByDesc('numero')
            ->first();
        if ($trimestre === null) {
            return ['detectees' => 0, 'envoyees' => 0, 'ignorees' => 0];
        }

        $periode = $annee->libelle.'-T'.$trimestre->numero;

        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $annee->id)
            ->where('statut', StatutInscription::Actif)
            ->with(['eleve', 'classe'])
            ->get();

        $detectees = [];
        foreach ($inscriptions as $inscription) {
            foreach ($this->candidates($inscription, $config, $annee, $trimestre) as $candidate) {
                $detectees[] = $candidate + ['inscription' => $inscription, 'periode' => $periode];
            }
        }

        $envoyees = 0;
        $ignorees = 0;
        foreach ($detectees as $candidat) {
            $dejaEnvoyee = AlerteEnvoyee::query()
                ->where('eleve_id', $candidat['inscription']->eleve_id)
                ->where('type', $candidat['type'])
                ->where('periode', $candidat['periode'])
                ->exists();
            if ($dejaEnvoyee) {
                continue;
            }

            if ($this->envoyer($candidat, $config)) {
                $envoyees++;
            } else {
                $ignorees++;
            }
        }

        return ['detectees' => count($detectees), 'envoyees' => $envoyees, 'ignorees' => $ignorees];
    }

    /** @return list<array{type: string, detail: string, contenu: string}> */
    private function candidates(
        Inscription $inscription,
        ConfigAlerte $config,
        AnneeScolaire $annee,
        Trimestre $trimestre
    ): array {
        $candidats = [];
        $eleve = $inscription->eleve;
        $classe = $inscription->classe;
        $classeNom = $classe->nom;
        $nom = trim(($eleve->prenoms ?? '').' '.($eleve->nom ?? ''));

        $moyenne = $this->moyenneTrimestre($inscription, $trimestre);
        if ($moyenne !== null && $moyenne < $config->seuil_moyenne) {
            $candidats[] = [
                'type' => 'moyenne',
                'detail' => "Moyenne de $moyenne/20 (< seuil {$config->seuil_moyenne}) — $classeNom",
                'contenu' => "Alerte ColLyc : la moyenne de $nom ($classeNom) est de $moyenne/20 ce trimestre. Merci de soutenir votre enfant.",
            ];
        }

        if ($config->notifier_decrochage) {
            $decrochage = $this->decrochage($inscription, $trimestre, $config->seuil_moyenne);
            if ($decrochage !== null) {
                $candidats[] = [
                    'type' => 'decrochage',
                    'detail' => 'Baisse '.$decrochage.' points entre semestres — '.$classe,
                    'contenu' => "Alerte ColLyc : baisse sensible ({$decrochage} pts) de la moyenne de $nom ($classeNom). Un accompagnement est recommandé.",
                ];
            }
        }

        if ($config->notifier_absences) {
            $absences = $this->absencesNonJustifiees($eleve->id, $annee);
            if ($absences >= $config->seuil_absences) {
                $candidats[] = [
                    'type' => 'absences',
                    'detail' => "$absences absence(s) non justifiée(s) — $classeNom",
                    'contenu' => "Alerte ColLyc : $nom ($classeNom) totalise $absences absence(s) non justifiée(s). Merci d'en discuter avec votre enfant.",
                ];
            }
        }

        $conduite = Conduite::query()
            ->where('inscription_id', $inscription->id)
            ->where('trimestre_id', $trimestre->id)
            ->first();
        if ($conduite !== null && $conduite->note < $config->seuil_conduite) {
            $candidats[] = [
                'type' => 'conduite',
                'detail' => "Note de conduite {$conduite->note}/20 (< seuil {$config->seuil_conduite}) — $classeNom",
                'contenu' => "Alerte ColLyc : la conduite de $nom ($classeNom) est notée {$conduite->note}/20 ce trimestre. Merci d'en parler avec votre enfant.",
            ];
        }

        return $candidats;
    }

    private function moyenneTrimestre(Inscription $inscription, Trimestre $trimestre): ?float
    {
        $moyenne = $inscription->notes()
            ->whereNotNull('valeur')
            ->whereHas('evaluation', fn ($q) => $q->where('trimestre_id', $trimestre->id))
            ->avg('valeur');

        return $moyenne === null ? null : round((float) $moyenne, 2);
    }

    private function decrochage(Inscription $inscription, Trimestre $trimestre, float $seuil): ?float
    {
        $bulletin = $inscription->bulletins()->where('trimestre_id', $trimestre->id)->first();
        if ($bulletin === null || $bulletin->moyenne_semestre_precedent === null) {
            return null;
        }

        $ecart = round((float) $bulletin->moyenne_semestre_precedent - (float) $bulletin->moyenne_generale, 1);
        if ($ecart >= 2 && (float) $bulletin->moyenne_generale < $seuil) {
            return $ecart;
        }

        return null;
    }

    private function absencesNonJustifiees(int $eleveId, AnneeScolaire $annee): int
    {
        return Absence::query()
            ->where('eleve_id', $eleveId)
            ->where('justifiee', false)
            ->when($annee->date_debut !== null, fn ($q) => $q->whereDate('date_absence', '>=', $annee->date_debut))
            ->when($annee->date_fin !== null, fn ($q) => $q->whereDate('date_absence', '<=', $annee->date_fin))
            ->count();
    }

    /** @param array<string, mixed> $candidat */
    private function envoyer(array $candidat, ConfigAlerte $config): bool
    {
        /** @var Inscription $inscription */
        $inscription = $candidat['inscription'];
        $eleve = $inscription->eleve;

        $destinataire = match ($config->canal) {
            'email' => $eleve->tuteur_email,
            default => $eleve->tuteur_telephone,
        };
        if (blank($destinataire)) {
            return false;
        }

        $contenu = $candidat['contenu'];
        $statut = 'envoye';

        if ($config->canal === 'email') {
            Mail::to($eleve->tuteur_email, $eleve->tuteur_nom)
                ->send(new MessageMail('Alerte automatique ColLyc', $contenu, $eleve));
        } else {
            $statut = $this->sms->envoyer($destinataire, $contenu, $eleve->etablissement_id) ? 'envoye' : 'erreur';
        }

        $message = Message::query()->create([
            'canal' => $config->canal,
            'sujet' => 'Alerte automatique ColLyc ('.$candidat['type'].')',
            'contenu' => $contenu,
            'statut' => $statut,
            'destinataires_count' => 1,
            'destinataires' => [[
                'nom' => trim(($eleve->prenoms ?? '').' '.($eleve->nom ?? '')),
                'tuteur' => $eleve->tuteur_nom ?? 'Tuteur',
                'email' => $eleve->tuteur_email,
                'telephone' => $eleve->tuteur_telephone,
            ]],
        ]);

        AlerteEnvoyee::query()->create([
            'eleve_id' => $eleve->id,
            'type' => $candidat['type'],
            'canal' => $config->canal,
            'periode' => $candidat['periode'],
            'message_id' => $message->id,
            'detail' => $candidat['detail'],
            'destinataire' => $destinataire,
        ]);

        return true;
    }
}
