<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Calendrier scolaire
    |--------------------------------------------------------------------------
    |
    | Cadre officiel : arrêté interministériel n°010 portant organisation de
    | l'année scolaire 2025-2026 (pré-rentrée au 08/09/2025, reprise des
    | activités pédagogiques au 14/09/2026).
    |
    | Le samedi n'est PAS un jour de cours officiel : c'est un jour de
    | rattrapage facultatif choisi par l'enseignant. Il n'est donc jamais
    | compté dans un volume horaire, mais reste autorisé en récupération.
    |
    */

    /*
    | Libellé de l'année scolaire active. Sert de repli lorsque la table
    | `annee_scolaires` ne contient aucune année marquée active.
    */
    'annee_scolaire_active' => env('CALENDRIER_ANNEE_ACTIVE', '2025-2026'),

    /*
    |--------------------------------------------------------------------------
    | Squelette de l'année scolaire officielle
    |--------------------------------------------------------------------------
    |
    | Rentrée, fin d'année et les trois trimestres. C'est la seule copie de ces
    | dates dans le projet : le seeder de démonstration et l'inscription d'une
    | nouvelle école la lisent tous les deux, pour qu'une école de démonstration
    | et une école réelle ne divergent jamais sur le calcul des volumes horaires.
    |
    | Ces dates changent à chaque arrêté ministériel. Les mettre à jour ici,
    | avec CALENDRIER_ANNEE_ACTIVE, et nulle part ailleurs.
    |
    */

    'annee_scolaire' => [
        'libelle' => env('CALENDRIER_ANNEE_LIBELLE', '2025-2026'),
        'date_debut' => env('CALENDRIER_ANNEE_DEBUT', '2025-09-15'),
        'date_fin' => env('CALENDRIER_ANNEE_FIN', '2026-09-13'),

        'trimestres' => [
            ['numero' => 1, 'date_debut' => '2025-09-15', 'date_fin' => '2025-12-19'],
            ['numero' => 2, 'date_debut' => '2026-01-05', 'date_fin' => '2026-04-01'],
            ['numero' => 3, 'date_debut' => '2026-04-16', 'date_fin' => '2026-06-26'],
        ],
    ],

    /*
    | Jours de la semaine ouvrés (1 = lundi ... 7 = dimanche, cf. Carbon).
    | Le samedi (6) est volontairement absent.
    */
    'jours_ouvres' => [1, 2, 3, 4, 5],

    'samedi_rattrapage_autorise' => true,

    /*
    | Garde-fous d'écriture : par défaut, une note ou une absence ne peut pas
    | être positionnée sur un jour qui n'est pas un jour de cours officiel.
    */
    'autoriser_notes_jours_non_ouvres' => false,
    'autoriser_absences_jours_non_ouvres' => false,

    /*
    | Durée de vie du cache des jours fériés / périodes non-cours.
    */
    'cache_ttl' => 3600,

];
