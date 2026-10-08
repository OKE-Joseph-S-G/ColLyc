<?php

namespace App\Services;

use App\Enums\PeriodeNonCoursType;
use App\Models\AnneeScolaire;
use App\Models\JourFerie;
use App\Models\PeriodeNonCours;
use App\Models\Trimestre;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Source de vérité unique du calendrier scolaire officiel du Bénin
 * (arrêté interministériel n°010 — année scolaire 2025-2026).
 *
 * Deux notions sont volontairement distinctes et ne doivent jamais être confondues :
 *  - le jour de cours officiel (lundi → vendredi, hors chômé et hors période non-cours) ;
 *  - le jour de rattrapage, facultatif, choisi par l'enseignant (samedi, congés, vacances).
 *
 * Toutes les méthodes reçoivent la date à interroger : aucune n'appelle `now()`
 * en interne, ce qui les rend testables sans voyage dans le temps.
 */
final class CalendrierScolaireService
{
    /** Nombre maximal de jours inspectés par `prochainJourOuvre` avant d'abandonner. */
    private const MAX_JOURS_RECHERCHE = 400;

    /** Motif de refus : samedi, jamais un jour de cours officiel. */
    public const MOTIF_SAMEDI = 'Samedi (cours non officiels, réservé au rattrapage facultatif)';

    /** Motif de refus : jour férié chômé. */
    public const MOTIF_FERIE = 'Férié chômé';

    /** Motif de refus : jour de semaine non ouvré (dimanche par défaut). */
    public const MOTIF_WEEK_END = 'Week-end';

    /** Jours de semaine acceptés par la grille d'emploi du temps, index 0 = lundi. */
    private const JOURS_SEMAINE = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    /**
     * Analyse complète d'une date, modèles Eloquent inclus.
     *
     * Réservé aux appels ponctuels (contrôleurs, garde-fous). Les méthodes de
     * comptage utilisent `analyser()`, qui s'appuie uniquement sur le cache.
     *
     * @return array{
     *     jour_ouvre: bool,
     *     jour_cours: bool,
     *     samedi: bool,
     *     autorise_rattrapage: bool,
     *     motif_refus: ?string,
     *     periode: ?PeriodeNonCours,
     *     fete: ?JourFerie,
     *     trimestre: ?Trimestre
     * }
     */
    public function evaluer(DateTimeInterface|string $date): array
    {
        return [
            ...$this->analyser($date),
            'periode' => $this->periodeDe($date),
            'fete' => $this->feteDe($date),
            'trimestre' => $this->trimestreDe($date),
        ];
    }

    /**
     * Jour de cours officiel : jour de semaine ouvré (lundi → vendredi),
     * hors jour férié chômé et hors période non-cours. Le samedi en est exclu
     * puisqu'il ne figure pas dans `calendrier.jours_ouvres`.
     */
    public function estJourOuvre(DateTimeInterface|string $date): bool
    {
        return $this->analyser($date)['jour_ouvre'];
    }

    /**
     * Jour où une note ou une absence peut être positionnée.
     *
     * Le samedi n'étant pas un jour ouvré, il ne peut jamais porter de note : un
     * cours de rattrapage se déclare sur le jour de cours officiel de remplacement.
     * Le décompte des jours de travail d'un trimestre passe par `estJourOuvre`,
     * jamais par ce test : une période peut être incluse sans être ouvrée.
     */
    public function estJourCours(DateTimeInterface|string $date): bool
    {
        return $this->analyser($date)['jour_cours'];
    }

    /**
     * Récupération possible par l'enseignant : le samedi (hors cours officiels) et
     * les jours de congé / vacances. Un jour férié chômé n'est jamais rattrapable.
     */
    public function estAutoriseRattrapage(DateTimeInterface|string $date): bool
    {
        return $this->analyser($date)['autorise_rattrapage'];
    }

    /** Raison lisible du refus, ou null si le jour est un jour de cours officiel. */
    public function motifRefus(DateTimeInterface|string $date): ?string
    {
        return $this->analyser($date)['motif_refus'];
    }

    /**
     * Nombre de jours de cours sur une plage, fériés chômés et périodes non-cours exclus.
     *
     * Le congé de détente, situé à l'intérieur du T2, est ainsi retranché du volume
     * du T2 sans jamais allonger les bornes du trimestre.
     *
     * @param  DateTimeInterface|string  $debut  premier jour inclus
     * @param  DateTimeInterface|string  $fin  dernier jour inclus
     * @param  int|null  $trimestreId  restreint le décompte aux bornes du trimestre
     */
    public function joursTravailEntre(DateTimeInterface|string $debut, DateTimeInterface|string $fin, ?int $trimestreId = null): int
    {
        $jour = $this->jour($debut);
        $dernier = $this->jour($fin);

        if ($trimestreId !== null) {
            $trimestre = Trimestre::query()->find($trimestreId);

            if ($trimestre === null) {
                return 0;
            }

            $jour = $jour->max($this->jour($trimestre->date_debut));
            $dernier = $dernier->min($this->jour($trimestre->date_fin));
        }

        $total = 0;

        while ($jour->lessThanOrEqualTo($dernier)) {
            if ($this->estJourOuvre($jour)) {
                $total++;
            }

            $jour = $jour->addDay();
        }

        return $total;
    }

    /** Période non-cours contenant la date (bornes incluses), toutes catégories confondues. */
    public function periodeDe(DateTimeInterface|string $date): ?PeriodeNonCours
    {
        return PeriodeNonCours::query()
            ->contenant($this->jour($date))
            ->orderBy('date_debut')
            ->first();
    }

    /** Jour férié à la date donnée, chômé ou non. */
    public function feteDe(DateTimeInterface|string $date): ?JourFerie
    {
        return JourFerie::query()
            ->whereDate('date', $this->jour($date)->toDateString())
            ->first();
    }

    /** Trimestre dont les bornes contiennent la date. */
    public function trimestreDe(DateTimeInterface|string $date): ?Trimestre
    {
        $jour = $this->jour($date)->toDateString();

        return Trimestre::query()
            ->whereDate('date_debut', '<=', $jour)
            ->whereDate('date_fin', '>=', $jour)
            ->orderByDesc('annee_scolaire_id')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Prochain jour de cours officiel à partir d'une date (date de report proposée).
     *
     * @param  bool  $inclureLeJourMeme  false pour avancer d'au moins un jour
     */
    public function prochainJourOuvre(DateTimeInterface|string $date, bool $inclureLeJourMeme = true): Carbon
    {
        $candidat = $this->jour($date);
        $limite = $candidat->addDays(self::MAX_JOURS_RECHERCHE);

        if (! $inclureLeJourMeme) {
            $candidat = $candidat->addDay();
        }

        while ($candidat->lessThanOrEqualTo($limite)) {
            if ($this->estJourOuvre($candidat)) {
                return Carbon::parse($candidat->toDateString())->startOfDay();
            }

            $candidat = $candidat->addDay();
        }

        throw new RuntimeException(
            sprintf(
                'Aucun jour ouvré trouvé dans les %d jours suivant %s : le calendrier scolaire est incomplet.',
                self::MAX_JOURS_RECHERCHE,
                $this->jour($date)->toDateString(),
            )
        );
    }

    /** Année scolaire active (table d'abord, libellé de configuration en repli). */
    public function anneeActive(): ?AnneeScolaire
    {
        return AnneeScolaire::query()
            ->where('active', true)
            ->orderByDesc('id')
            ->first()
            ?? AnneeScolaire::query()
                ->where('libelle', config('calendrier.annee_scolaire_active'))
                ->first();
    }

    /**
     * Raison pour laquelle un jour de la grille HEBDOMADAIRE est inutilisable.
     *
     * `emploi_du_temps.jour` décrit une récurrence et ne porte donc aucune date :
     * impossible d'y oppose une fête isolée (le 01/05 n'efface pas le vendredi).
     * On ne renvoie donc un motif que si le jour de semaine est entièrement
     * dépourvu de cours sur l'année active. Le samedi reste toujours utilisable :
     * c'est le jour de rattrapage choisi par l'enseignant.
     *
     * @return string|null null si ce jour de semaine porte des cours
     */
    public function motifRefusHebdomadaire(string $jourDeSemaine): ?string
    {
        $rang = array_search(mb_strtolower(trim($jourDeSemaine)), self::JOURS_SEMAINE, true);

        if ($rang === false) {
            return null;
        }

        // `JOURS_SEMAINE` est indexé 0 = lundi, `dayOfWeekIso` 1 = lundi.
        $iso = $rang + 1;

        $annee = $this->anneeActive();

        if ($annee === null || $annee->date_debut === null || $annee->date_fin === null) {
            return null;
        }

        $samediRattrapable = $iso === Carbon::SATURDAY
            && (bool) config('calendrier.samedi_rattrapage_autorise', true);

        $jour = CarbonImmutable::instance($annee->date_debut)->startOfDay();
        $dernier = CarbonImmutable::instance($annee->date_fin)->startOfDay();
        $motif = null;

        while ($jour->lessThanOrEqualTo($dernier)) {
            if ($jour->dayOfWeekIso !== $iso) {
                $jour = $jour->addDay();

                continue;
            }

            if ($this->estJourCours($jour) || ($samediRattrapable && $this->estAutoriseRattrapage($jour))) {
                return null;
            }

            $motif ??= $this->motifRefus($jour);
            $jour = $jour->addDay();
        }

        return $motif;
    }

    /** Vide le cache des règles d'une année (à appeler après toute modification du calendrier). */
    public function oublierCache(?int $annee = null): void
    {
        $annee ??= (int) Carbon::now()->format('Y');

        Cache::forget($this->cleCache('jours-feries', $annee));
        Cache::forget($this->cleCache('periodes-non-cours', $annee));
    }

    /** Vide le cache des règles de toutes les années couvertes par une plage de dates. */
    public function oublierCacheDe(DateTimeInterface|string $debut, DateTimeInterface|string $fin): void
    {
        $premiereAnnee = (int) $this->jour($debut)->format('Y');
        $derniereAnnee = (int) $this->jour($fin)->format('Y');

        for ($annee = min($premiereAnnee, $derniereAnnee); $annee <= max($premiereAnnee, $derniereAnnee); $annee++) {
            $this->oublierCache($annee);
        }
    }

    /**
     * Règles applicables à une date, lues depuis le cache (aucune requête Eloquent).
     *
     * @return array{
     *     jour_ouvre: bool,
     *     jour_cours: bool,
     *     samedi: bool,
     *     autorise_rattrapage: bool,
     *     motif_refus: ?string
     * }
     */
    private function analyser(DateTimeInterface|string $date): array
    {
        $jour = $this->jour($date);
        $annee = (int) $jour->format('Y');
        $samedi = $jour->dayOfWeekIso === Carbon::SATURDAY;

        $fete = $this->regleFeteChomeDe($jour, $annee);
        $periode = $this->reglePeriodeBloquanteDe($jour, $annee);

        $motif = match (true) {
            $fete !== null => $this->motifFete($fete['libelle']),
            $periode !== null => $this->motifPeriode($periode['libelle'], $periode['type']),
            in_array($jour->dayOfWeekIso, $this->joursOuvres(), true) => null,
            $samedi => self::MOTIF_SAMEDI,
            default => self::MOTIF_WEEK_END,
        };

        $samediRattrapable = $samedi && (bool) config('calendrier.samedi_rattrapage_autorise', true);

        return [
            'jour_ouvre' => $motif === null,
            'jour_cours' => $motif === null,
            'samedi' => $samedi,
            'autorise_rattrapage' => $fete === null && ($samediRattrapable || $periode !== null),
            'motif_refus' => $motif,
        ];
    }

    /** @return list<int> */
    private function joursOuvres(): array
    {
        return array_map(intval(...), (array) config('calendrier.jours_ouvres', [1, 2, 3, 4, 5]));
    }

    /**
     * Jours fériés chômés d'une année, indexés par date `Y-m-d`.
     *
     * Seuls des tableaux simples sont mis en cache : le magasin « database » sérialise
     * ses valeurs, et un tableau ne peut pas devenir une classe non résolue à la
     * relecture contrairement à une Collection.
     *
     * @return array<string, array{libelle: string}>
     */
    private function reglesFeries(int $annee): array
    {
        return Cache::remember(
            $this->cleCache('jours-feries', $annee),
            Carbon::now()->addSeconds((int) config('calendrier.cache_ttl', 3600)),
            fn (): array => JourFerie::query()
                ->where('chome', true)
                ->whereYear('date', $annee)
                ->orderBy('date')
                ->get()
                ->mapWithKeys(fn (JourFerie $fete): array => [
                    $fete->date->format('Y-m-d') => ['libelle' => $fete->libelle],
                ])
                ->all(),
        );
    }

    /**
     * Périodes non-cours chevauchant une année, à plat : le cache ne transporte que
     * des règles immuables, jamais des modèles Eloquent mutables.
     *
     * @return list<array{libelle: string, type: string, debut: string, fin: string, ouvres: bool}>
     */
    private function reglesPeriodes(int $annee): array
    {
        return Cache::remember(
            $this->cleCache('periodes-non-cours', $annee),
            Carbon::now()->addSeconds((int) config('calendrier.cache_ttl', 3600)),
            fn (): array => PeriodeNonCours::query()
                ->whereDate('date_debut', '<=', $annee.'-12-31')
                ->whereDate('date_fin', '>=', $annee.'-01-01')
                ->orderBy('date_debut')
                ->get()
                ->map(fn (PeriodeNonCours $periode): array => [
                    'libelle' => $periode->libelle,
                    'type' => $periode->type instanceof PeriodeNonCoursType
                        ? $periode->type->value
                        : (string) $periode->type,
                    'debut' => $periode->date_debut->format('Y-m-d'),
                    'fin' => $periode->date_fin->format('Y-m-d'),
                    'ouvres' => (bool) $periode->jours_ouvres_inclus,
                ])
                ->values()
                ->all(),
        );
    }

    /**
     * Règle « férié chômé » s'appliquant à la date.
     *
     * @return array{libelle: string}|null
     */
    private function regleFeteChomeDe(CarbonImmutable $jour, int $annee): ?array
    {
        return $this->reglesFeries($annee)[$jour->format('Y-m-d')] ?? null;
    }

    /**
     * Règle de période non-cours retirant les jours de cours à la date donnée.
     *
     * @return array{libelle: string, type: string, debut: string, fin: string, ouvres: bool}|null
     */
    private function reglePeriodeBloquanteDe(CarbonImmutable $jour, int $annee): ?array
    {
        $cle = $jour->format('Y-m-d');

        foreach ($this->reglesPeriodes($annee) as $periode) {
            if ($periode['ouvres'] === false && $periode['debut'] <= $cle && $cle <= $periode['fin']) {
                return $periode;
            }
        }

        return null;
    }

    private function motifFete(string $libelle): string
    {
        return $libelle === '' ? self::MOTIF_FERIE : self::MOTIF_FERIE.' : '.$libelle;
    }

    private function motifPeriode(string $libelle, string $type): string
    {
        $prefixe = PeriodeNonCoursType::tryFrom($type)?->label();

        if ($prefixe === null || $libelle === '') {
            return $libelle === '' ? ($prefixe ?? 'Période non-cours') : $libelle;
        }

        return str_starts_with($libelle, $prefixe) ? $libelle : "{$prefixe} : {$libelle}";
    }

    private function cleCache(string $suffixe, int $annee): string
    {
        return "calendrier.scolaire:{$suffixe}:{$annee}";
    }

    private function jour(DateTimeInterface|string $date): CarbonImmutable
    {
        $jour = $date instanceof DateTimeInterface
            ? CarbonImmutable::instance($date)
            : CarbonImmutable::parse($date);

        return $jour->startOfDay();
    }
}
