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
        .etablissement { margin-top: 6px; padding: 5px 8px; border: 1.5px solid #1a5c2e; border-radius: 3px; background-color: #f2f7f4; text-align: center; }
        .etablissement .nom { font-size: 12px; font-weight: bold; color: #1a5c2e; text-transform: uppercase; }
        .etablissement .sigle { font-size: 10px; font-weight: bold; color: #1a5c2e; }
        .etablissement .logo { max-height: 46px; max-width: 60px; }
        .etablissement .mentions { font-size: 7.5px; color: #444; }
        .titre { text-align: center; margin: 10px 0 6px 0; }
        .titre h2 { font-size: 13px; text-transform: uppercase; letter-spacing: 1px; }
        .identite { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .identite td { border: 1px solid #999; padding: 4px 6px; font-size: 9.5px; }
        .identite .label { background-color: #e8ede9; font-weight: bold; width: 18%; }
        table.releve { width: 100%; border-collapse: collapse; }
        table.releve th { background-color: #1a5c2e; color: white; padding: 5px 3px; font-size: 9px; text-align: center; border: 1px solid #14472a; }
        table.releve td { border: 1px solid #b5bfc9; padding: 6px; text-align: center; font-size: 10px; }
        table.releve td.t1 { background-color: #f2f7f4; text-align: left; font-weight: bold; }
        .absence { color: #b30000; font-style: italic; }
        .moyenne-annuelle { margin-top: 10px; border: 1.5px solid #1a5c2e; background-color: #f2f7f4; padding: 8px 12px; font-size: 11px; text-align: center; }
        .moyenne-annuelle .valeur { font-size: 16px; font-weight: bold; color: #1a5c2e; }
        .signatures { margin-top: 22px; width: 100%; border-collapse: collapse; }
        .signatures td { width: 50%; padding: 6px; text-align: center; font-size: 9px; }
        .signatures .zone { margin-top: 30px; border-top: 1px solid #555; padding-top: 2px; font-style: italic; }
        .pied { position: fixed; bottom: -20px; left: 0; right: 0; text-align: center; font-size: 7.5px; color: #777; }
    </style>
</head>
<body>

    <div class="entete-republique">
        <div class="republique">République du Bénin</div>
        <div>Ministère des Enseignements Secondaire, Technique et de la Formation Professionnelle</div>
        <div class="devise">Fraternité — Justice — Travail</div>
    </div>

    <div class="etablissement">
        @if ($etablissement?->logoDataUri())
            <img class="logo" src="{{ $etablissement->logoDataUri() }}" alt="Logo"><br>
        @endif
        <div class="nom">
            {{ $etablissement?->nom ?? 'ÉTABLISSEMENT' }}
            @if ($etablissement?->sigle) ({{ $etablissement->sigle }}) @endif
        </div>
        <div>Année scolaire {{ $anneeLibelle }}</div>
        @if ($etablissement?->entete)
            <div class="mentions">{{ $etablissement->entete }}</div>
        @endif
        @if ($etablissement?->rccm || $etablissement?->ineps)
            <div class="mentions">
                @if ($etablissement->rccm) RCCM : {{ $etablissement->rccm }} @endif
                @if ($etablissement->ineps) · INEPS : {{ $etablissement->ineps }} @endif
            </div>
        @endif
    </div>

    <div class="titre">
        <h2>Relevé annuel de notes</h2>
    </div>

    <table class="identite">
        <tr>
            <td class="label">Matricule</td>
            <td>{{ $eleve->matricule }}</td>
            <td class="label">Nom & Prénoms</td>
            <td colspan="3"><strong>{{ strtoupper($eleve->nom) }} {{ $eleve->prenoms }}</strong></td>
        </tr>
        <tr>
            <td class="label">Classe</td>
            <td>{{ $bulletins->first()?->inscription?->classe?->nom ?? '—' }}</td>
            <td class="label">Sexe</td>
            <td>{{ ($eleve->sexe?->value ?? '') === 'M' ? 'Masculin' : 'Féminin' }}</td>
        </tr>
    </table>

    @php
        $somme = 0;
        $nb = 0;
        $couleur = fn (float $m): string => $m >= 10 ? '#1a5c2e' : '#b30000';
    @endphp

    @if ($bulletins->isNotEmpty())
        <table class="releve">
            <thead>
                <tr>
                    <th style="text-align:left">Trimestre</th>
                    <th>Moyenne générale<br>/20</th>
                    <th>Rang</th>
                    <th>Effectif</th>
                    <th>Mention</th>
                    <th>Décision</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bulletins as $b)
                    @php
                        $somme += (float) $b->moyenne_generale;
                        $nb++;
                    @endphp
                    <tr>
                        <td class="t1">Trimestre {{ $b->trimestre?->numero }}</td>
                        <td style="font-weight:bold; color: {{ $couleur((float) $b->moyenne_generale) }}">
                            {{ number_format((float) $b->moyenne_generale, 2) }}
                        </td>
                        <td>{{ $b->rang }}ᵉ / {{ $b->effectif_classe }}</td>
                        <td>{{ $b->effectif_classe }}</td>
                        <td>{{ $b->mention?->label() ?? '—' }}</td>
                        <td>{{ $b->decision?->label() ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($nb > 0)
            <div class="moyenne-annuelle">
                Moyenne annuelle :
                <span class="valeur" style="color: {{ $couleur($somme / $nb) }}">
                    {{ number_format($somme / $nb, 2) }}
                </span>
                / 20
            </div>
        @endif
    @else
        <div class="absence">Aucun bulletin disponible pour l'année {{ $anneeLibelle }}.</div>
    @endif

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
    </table>

    <div class="pied">
        Relevé généré par ColLyc le {{ now()->format('d/m/Y à H:i') }}
    </div>

</body>
</html>