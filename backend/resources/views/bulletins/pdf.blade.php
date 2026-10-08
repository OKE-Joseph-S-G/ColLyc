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
        .titre-bulletin { text-align: center; margin: 10px 0 6px 0; }
        .titre-bulletin h2 { font-size: 13px; text-transform: uppercase; letter-spacing: 1px; }
        .titre-bulletin .periode { font-size: 10px; color: #444; }
        .identite { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .identite td { border: 1px solid #999; padding: 3px 6px; font-size: 9.5px; }
        .identite .label { background-color: #e8ede9; font-weight: bold; width: 16%; }
        table.notes { width: 100%; border-collapse: collapse; }
        table.notes th { background-color: #1a5c2e; color: white; padding: 4px 3px; font-size: 8.5px; text-align: center;
                         border: 1px solid #14472a; }
        table.notes td { border: 1px solid #b5bfc9; padding: 3.5px; text-align: center; font-size: 9.5px; }
        table.notes td.mat { text-align: left; font-weight: bold; }
        table.notes tr.conduite td { background-color: #fdf6e3; }
        table.notes tr.total td { background-color: #e8ede9; font-weight: bold; font-size: 10px; }
        .synthese { width: 100%; margin-top: 10px; border-collapse: collapse; }
        .synthese td { border: 1px solid #999; padding: 4px 8px; font-size: 10px; }
        .synthese .mg { font-size: 14px; font-weight: bold; color: #b30000; text-align: center; }
        .synthese .label { background-color: #e8ede9; font-weight: bold; }
        .mentions { margin-top: 6px; width: 100%; border-collapse: collapse; }
        .mentions td { border: 1px solid #999; padding: 3px 8px; font-size: 8.5px; text-align: center; }
        .mentions .actif { background-color: #1a5c2e; color: white; font-weight: bold; }
        .appreciation { margin-top: 8px; border: 1px solid #999; padding: 5px 8px; min-height: 30px; font-size: 9.5px; }
        .signatures { margin-top: 12px; width: 100%; border-collapse: collapse; }
        .signatures td { width: 50%; padding: 6px; text-align: center; font-size: 9px; }
        .signatures .zone { margin-top: 28px; border-top: 1px solid #555; padding-top: 2px; font-style: italic; }
        .pied { position: fixed; bottom: -20px; left: 0; right: 0; text-align: center; font-size: 7.5px; color: #777; }
    </style>
</head>
<body>

    {{-- En-tête officiel --}}
    <div class="entete-republique">
        <div class="republique">République du Bénin</div>
        <div>Ministère des Enseignements Secondaire, Technique et de la Formation Professionnelle</div>
        <div class="devise">Fraternité — Justice — Travail</div>
    </div>

    @php($etab = $bulletin->inscription?->classe?->etablissement)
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
            <div>Année scolaire {{ $anneeLibelle }}</div>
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

    <div class="titre-bulletin">
        <h2>Bulletin de notes — Trimestre {{ $bulletin->trimestre?->numero }}</h2>
        <div class="periode">
            Classe : <strong>{{ $bulletin->inscription?->classe?->nom }}</strong>
        </div>
    </div>

    {{-- Identité de l'élève --}}
    <table class="identite">
        <tr>
            <td class="label">Matricule</td><td>{{ $eleve['matricule'] }}</td>
            <td class="label">Nom & Prénoms</td><td colspan="3"><strong>{{ strtoupper($eleve['nom']) }} {{ $eleve['prenoms'] }}</strong></td>
        </tr>
        <tr>
            <td class="label">Classe</td><td>{{ $bulletin->inscription?->classe?->nom }}</td>
            <td class="label">Effectif</td><td>{{ $bulletin->effectif_classe }}</td>
            <td class="label">Sexe</td><td>{{ $eleve['sexe'] === 'M' ? 'Masculin' : 'Féminin' }}</td>
        </tr>
    </table>

    {{-- Tableau des notes --}}
    <table class="notes">
        <thead>
            <tr>
                <th style="width:22%">Matières</th>
                <th>Moy.<br>Interros</th>
                <th>Moy.<br>Devoirs</th>
                <th>Moyenne<br>/20</th>
                <th>Coef.</th>
                <th>Moy. ×<br>Coef.</th>
                <th>Rang</th>
                <th style="width:18%">Appréciation</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lignes as $ligne)
                <tr class="{{ $ligne['est_conduite'] ? 'conduite' : '' }}">
                    <td class="mat">{{ $ligne['nom'] }}@if($ligne['est_conduite']) <small>(Conduite)</small>@endif</td>
                    <td>@if($ligne['nb_interros'] > 0){{ number_format($ligne['moyenne_interros'], 2) }}@else—@endif</td>
                    <td>@if($ligne['nb_devoirs'] > 0){{ number_format($ligne['moyenne_devoirs'], 2) }}@else—@endif</td>
                    <td><strong>{{ number_format($ligne['moyenne_matiere'], 2) }}</strong></td>
                    <td>{{ $ligne['coefficient'] }}</td>
                    <td>{{ number_format($ligne['moyenne_ponderee'], 2) }}</td>
                    <td>{{ $ligne['rang_matiere'] !== null ? $ligne['rang_matiere'].'ᵉ' : '—' }}</td>
                    <td>{{ $ligne['appreciation'] ?? '' }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>TOTAUX</td><td colspan="3"></td>
                <td>{{ number_format($bulletin->total_coefficients, 0) }}</td>
                <td>{{ number_format($bulletin->total_pondere, 2) }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>

    {{-- Synthèse --}}
    <table class="synthese">
        <tr>
            <td class="label" style="width:25%">Moyenne Générale</td>
            <td class="mg">{{ number_format($bulletin->moyenne_generale, 2) }} / 20</td>
            <td class="label" style="width:15%">Rang</td>
            <td style="width:20%"><strong>{{ $bulletin->rang }}ᵉ / {{ $bulletin->effectif_classe }}</strong></td>
        </tr>
        <tr>
            <td class="label">Mention</td><td>{{ $mention }}</td>
            <td class="label">Décision du Conseil</td><td><strong>{{ $decision }}</strong></td>
        </tr>
    </table>

    {{-- Échelle des mentions --}}
    <table class="mentions">
        <tr>
            <td class="{{ str_starts_with((string) $mention, 'Très') ? 'actif' : '' }}">TB ≥ 16</td>
            <td class="{{ $mention === 'Bien' ? 'actif' : '' }}">B : 14 – 16</td>
            <td class="{{ $mention === 'Assez Bien' ? 'actif' : '' }}">AB : 12 – 14</td>
            <td class="{{ $mention === 'Passable' ? 'actif' : '' }}">P : 10 – 12</td>
            <td class="{{ $mention === null ? 'actif' : '' }}">Insuffisant &lt; 10</td>
        </tr>
    </table>

    <div class="appreciation">
        <strong>Appréciation de la Direction :</strong>
        {{ $bulletin->appreciation_direction ?? '' }}
    </div>

    {{-- Signatures --}}
    <table class="signatures">
        <tr>
            <td>
                Le Professeur Principal
                <div class="zone">&nbsp;</div>
            </td>
            <td>
                Le Directeur des Études
                <div class="zone">&nbsp;</div>
            </td>
        </tr>
        <tr>
            <td>
                Le Parent / Tuteur
                <div class="zone">&nbsp;</div>
            </td>
            <td>
                Cachet de l'établissement
                <div class="zone">&nbsp;</div>
            </td>
        </tr>
    </table>

    <div class="pied">
        Bulletin généré par ColLyc le {{ now()->format('d/m/Y à H:i') }}
    </div>

</body>
</html>
