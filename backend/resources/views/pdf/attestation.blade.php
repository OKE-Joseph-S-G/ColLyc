<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1a1a1a; }
        .entete-republique { text-align: center; line-height: 1.5; }
        .entete-republique .republique { font-size: 13px; font-weight: bold; text-transform: uppercase; }
        .entete-republique .devise { font-size: 8px; font-style: italic; letter-spacing: 2px; }
        .etablissement { margin-top: 6px; padding: 5px 8px; border: 1.5px solid #1a5c2e; border-radius: 3px;
                         display: table; width: 100%; background-color: #f2f7f4; }
        .etablissement .col { display: table-cell; width: 33.3%; vertical-align: top; font-size: 9px; line-height: 1.45; }
        .etablissement .nom { font-size: 12px; font-weight: bold; color: #1a5c2e; text-transform: uppercase; text-align: center; }
        .etablissement .sigle { font-size: 10px; font-weight: bold; color: #1a5c2e; text-align: center; }
        .etablissement .logo { max-height: 46px; max-width: 60px; }
        .etablissement .mentions { font-size: 7.5px; color: #444; }
        .titre { text-align: center; margin: 22px 0 30px 0; }
        .titre h2 { font-size: 15px; text-transform: uppercase; letter-spacing: 2px; color: #1a5c2e; }
        .titre .periode { font-size: 10px; color: #444; margin-top: 4px; }
        .corps { margin: 0 8px; line-height: 2.1; text-align: justify; }
        .corps .identite { display: table; width: 100%; }
        .corps .identite .ligne { display: table-row; }
        .corps .identite .label, .corps .identite .valeur { display: table-cell; }
        .corps .identite .label { width: 22%; font-weight: bold; }
        .corps .identite .valeur { font-weight: bold; }
        .encadre { margin: 14px auto; padding: 18px 22px; border: 2px solid #1a5c2e; border-radius: 4px;
                  width: 72%; text-align: center; background-color: #f2f7f4; }
        .encadre .tout { font-size: 8px; text-transform: uppercase; letter-spacing: 3px; color: #1a5c2e; }
        .encadre .mg { font-size: 30px; font-weight: bold; color: #b30000; margin: 4px 0; }
        .encadre .resultat { font-size: 12px; font-weight: bold; text-transform: uppercase; }
        .signatures { position: fixed; bottom: -16px; left: 0; right: 0; width: 100%; margin-top: 48px; }
        .signatures td { width: 50%; padding: 6px; text-align: center; font-size: 9px; }
        .signatures .zone { margin-top: 42px; border-top: 1px solid #555; padding-top: 2px; font-style: italic; }
        .pied { position: fixed; bottom: -30px; left: 0; right: 0; text-align: center; font-size: 7.5px; color: #777; }
    </style>
</head>
<body>

    <div class="entete-republique">
        <div class="republique">République du Bénin</div>
        <div>Ministère des Enseignements Secondaire, Technique et de la Formation Professionnelle</div>
        <div class="devise">Fraternité — Justice — Travail</div>
    </div>

    @php($etab = $classe->etablissement)
    <div class="etablissement">
        <div class="col">
            @if ($etab?->logoDataUri())
                <img class="logo" src="{{ $etab->logoDataUri() }}" alt="Logo"><br>
            @endif
            @if ($etab?->rccm)
                <span class="mentions">RCCM : {{ $etab->rccm }}</span><br>
            @endif
            @if ($etab?->ineps)
                <span class="mentions">INEPS : {{ $etab->ineps }}</span>
            @endif
        </div>
        <div class="col nom">
            {{ $etab?->nom ?? 'ÉTABLISSEMENT' }}
            @if ($etab?->sigle)
                <div class="sigle">({{ $etab->sigle }})</div>
            @endif
            <div>Année scolaire {{ $trimestre->anneeScolaire?->libelle }}</div>
            @if ($etab?->entete)
                <div class="mentions">{{ $etab->entete }}</div>
            @endif
        </div>
        <div class="col" style="text-align:right">
            @if ($etab?->ville){{ $etab->ville }}<br>@endif
            Tél : {{ $etab?->telephone ?? '—' }}<br>
            Email : {{ $etab?->email ?? '—' }}
        </div>
    </div>

    <div class="titre">
        <h2>{{ $titre }}</h2>
        <div class="periode">Trimestre {{ $trimestre->numero }} — Année scolaire {{ $trimestre->anneeScolaire?->libelle }}</div>
    </div>

    <div class="corps">
        <div class="identite">
            <div class="ligne">
                <span class="label">Élève</span>
                <span class="valeur">{{ $bulletin->inscription->eleve?->prenoms }} {{ $bulletin->inscription->eleve?->nom }}</span>
            </div>
            <div class="ligne">
                <span class="label">Matricule</span>
                <span class="valeur">{{ $bulletin->inscription->eleve?->matricule }}</span>
            </div>
            <div class="ligne">
                <span class="label">Classe</span>
                <span class="valeur">{{ $bulletin->inscription->classe?->nom }}</span>
            </div>
            <div class="ligne">
                <span class="label">Établissement</span>
                <span class="valeur">{{ $etab?->nom ?? '—' }}</span>
            </div>
        </div>

        <p style="margin-top:16px">
            Je soussigné(e), Directeur(trice) de l'établissement {{ $etab?->nom ?? '—' }},
            certifie que l'élève <strong>{{ $bulletin->inscription->eleve?->prenoms }} {{ $bulletin->inscription->eleve?->nom }}</strong>,
            matricule {{ $bulletin->inscription->eleve?->matricule }}, {{ $portee ?? '' }},
            s'est classé(e) <strong>premier</strong> à l'issue du trimestre {{ $trimestre->numero }}
            de l'année scolaire {{ $trimestre->anneeScolaire?->libelle }}, avec la moyenne générale de :
        </p>

        <div class="encadre">
            <div class="tout">Moyenne générale</div>
            <div class="mg">{{ number_format((float) $bulletin->moyenne_generale, 2, ',', ' ') }}/20</div>
            <div class="resultat">{{ $bulletin->mention?->label() ?? '' }}</div>
        </div>

        <p>
            En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit,
            notamment pour ses dossiers d'orientation et la valorisation de son excellence au sein de la communauté scolaire.
        </p>

        <p style="margin-top:10px">Fait à {{ $etab?->ville ?? '…' }} , le {{ now()->format('d/m/Y') }}</p>
    </div>

    <table class="signatures">
        <tr>
            <td>
                <div class="zone">La Censure</div>
            </td>
            <td>
                <div class="zone">Le Directeur(trice)</div>
            </td>
        </tr>
    </table>

    <div class="pied">Document généré par {{ config('app.name') }} — Valable pour l'année scolaire {{ $trimestre->anneeScolaire?->libelle }}</div>

</body>
</html>