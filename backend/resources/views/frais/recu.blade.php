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
        .titre .numero-quittance { font-size: 11px; font-weight: bold; color: #b30000; }
        .identite { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .identite td { border: 1px solid #999; padding: 4px 6px; font-size: 9.5px; }
        .identite .label { background-color: #e8ede9; font-weight: bold; width: 18%; }
        table.detail { width: 100%; border-collapse: collapse; }
        table.detail th { background-color: #1a5c2e; color: white; padding: 4px 3px; font-size: 8.5px; text-align: center; border: 1px solid #14472a; }
        table.detail td { border: 1px solid #b5bfc9; padding: 5px; text-align: center; font-size: 9.5px; }
        .total { margin-top: 8px; width: 100%; border-collapse: collapse; }
        .total td { border: 1px solid #999; padding: 4px 8px; font-size: 10px; }
        .total .montant { font-size: 13px; font-weight: bold; color: #1a5c2e; text-align: center; }
        .signatures { margin-top: 24px; width: 100%; border-collapse: collapse; }
        .signatures td { width: 50%; padding: 6px; text-align: center; font-size: 9px; }
        .signatures .zone { margin-top: 34px; border-top: 1px solid #555; padding-top: 2px; font-style: italic; }
        .signature-img { max-height: 46px; max-width: 160px; }
        .cachet-img { max-height: 72px; max-width: 90px; opacity: .9; margin-top: 4px; }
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
        <div>Reçu daté du {{ $paiement->date_paiement?->format('d/m/Y') }}</div>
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
        <h2>Quittance / Reçu de paiement</h2>
        <div class="numero-quittance">N° {{ $paiement->recu_numero ?? '—' }}</div>
    </div>

    <table class="identite">
        <tr>
            <td class="label">Élève</td>
            <td><strong>{{ strtoupper($eleve?->nom ?? '') }} {{ $eleve?->prenoms ?? '' }}</strong></td>
            <td class="label">Matricule</td>
            <td>{{ $eleve?->matricule ?? '—' }}</td>
        </tr>
        <tr>
            <td class="label">Poste</td>
            <td><strong>{{ $frais?->libelle ?? 'Frais de scolarité' }}</strong></td>
            <td class="label">Référence</td>
            <td>{{ $paiement->reference ?? '—' }}</td>
        </tr>
    </table>

    <table class="detail">
        <thead>
            <tr>
                <th>Objet</th>
                <th>Mode</th>
                <th>Montant (FCFA)</th>
                <th>Date</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $frais?->libelle ?? 'Frais de scolarité' }}</td>
                <td>{{ str_replace('_', ' ', ucfirst($paiement->mode_paiement)) }}</td>
                <td>{{ number_format((float) $paiement->montant, 0, ',', ' ') }}</td>
                <td>{{ $paiement->date_paiement?->format('d/m/Y') }}</td>
            </tr>
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td class="montant">Total payé : {{ number_format((float) $paiement->montant, 0, ',', ' ') }} FCFA</td>
        </tr>
    </table>

    <table class="signatures">
        <tr>
            <td>
                Le Parent / Tuteur
                <div class="zone">&nbsp;</div>
            </td>
            <td>
                L'Intendant / Direction
                @if ($etablissement?->signatureDataUri())
                    <img class="signature-img" src="{{ $etablissement->signatureDataUri() }}" alt="Signature"><br>
                @endif
                <div class="zone">&nbsp;</div>
                @if ($etablissement?->cachetDataUri())
                    <img class="cachet-img" src="{{ $etablissement->cachetDataUri() }}" alt="Cachet">
                @endif
            </td>
        </tr>
    </table>

    <div class="pied">
        Reçu généré par ColLyc le {{ now()->format('d/m/Y à H:i') }} — Conservé pour les dossiers de l'établissement.
    </div>

</body>
</html>