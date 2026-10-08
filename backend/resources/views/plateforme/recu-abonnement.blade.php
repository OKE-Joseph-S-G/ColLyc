<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1a1a1a; }
        .entete { border-bottom: 2px solid #1d4ed8; padding-bottom: 8px; }
        .entete .marque { font-size: 20px; font-weight: bold; color: #1d4ed8; letter-spacing: 1px; }
        .entete .slogan { font-size: 8.5px; color: #555; }
        .entete .coordonnees { text-align: right; font-size: 8.5px; color: #555; line-height: 1.5; }
        .bloc-client { margin-top: 12px; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 3px; background-color: #f8fafc; }
        .bloc-client .label { font-size: 7.5px; text-transform: uppercase; letter-spacing: 1px; color: #64748b; }
        .bloc-client .nom { font-size: 12px; font-weight: bold; color: #0f172a; }
        .titre { text-align: center; margin: 14px 0 8px 0; }
        .titre h2 { font-size: 15px; text-transform: uppercase; letter-spacing: 1.5px; }
        .titre .numero { font-size: 11px; font-weight: bold; color: #b91c1c; }
        table.detail { width: 100%; border-collapse: collapse; }
        table.detail th { background-color: #1d4ed8; color: white; padding: 5px 4px; font-size: 8.5px; text-align: left; }
        table.detail td { border: 1px solid #cbd5e1; padding: 6px; font-size: 9.5px; text-align: left; }
        table.detail td.montant { text-align: right; }
        table.total { margin-top: 10px; width: 100%; border-collapse: collapse; }
        table.total td { border: 1px solid #94a3b8; padding: 6px 8px; font-size: 10px; }
        table.total td.valeur { text-align: right; font-size: 13px; font-weight: bold; color: #1d4ed8; }
        table.infos { margin-top: 12px; width: 100%; border-collapse: collapse; }
        table.infos td { border: 1px solid #cbd5e1; padding: 5px 8px; font-size: 9px; }
        table.infos .label { background-color: #f1f5f9; font-weight: bold; width: 26%; }
        .note { margin-top: 12px; padding: 6px 8px; font-size: 8.5px; font-style: italic; color: #475569; border-left: 3px solid #cbd5e1; }
        .signature { margin-top: 34px; width: 100%; border-collapse: collapse; }
        .signature td { width: 50%; padding: 6px; text-align: center; font-size: 9px; }
        .signature .zone { margin-top: 40px; border-top: 1px solid #555; padding-top: 2px; font-style: italic; }
        .signature-img { max-height: 44px; max-width: 150px; }
        .cachet-img { max-height: 70px; max-width: 90px; opacity: .9; margin-top: 4px; }
        .pied { position: fixed; bottom: -20px; left: 0; right: 0; text-align: center; font-size: 7.5px; color: #94a3b8; }
    </style>
</head>
<body>

    <table class="entete" width="100%">
        <tr>
            <td>
                <div class="marque">ColLyc</div>
                <div class="slogan">Plateforme de gestion scolaire</div>
            </td>
            <td class="coordonnees">
                ColLyc — Contact : support@collyc.bj<br>
                Reçu d'abonnement émis par ColLyc
            </td>
        </tr>
    </table>

    <div class="bloc-client">
        <div class="label">Client</div>
        <div class="nom">{{ $etablissement?->nom ?? 'ÉTABLISSEMENT' }} @if ($etablissement?->sigle) ({{ $etablissement->sigle }}) @endif</div>
        <div>
            @if ($etablissement?->ville) {{ $etablissement->ville }} @endif
            @if ($etablissement?->code) · Code client : {{ $etablissement->code }} @endif
        </div>
    </div>

    <div class="titre">
        <h2>Reçu de paiement d'abonnement</h2>
        <div class="numero">N° {{ $paiement->recu_numero ?? '—' }}</div>
    </div>

    <table class="detail">
        <thead>
            <tr>
                <th>Désignation</th>
                <th>Période couverte</th>
                <th>Montant (FCFA)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Abonnement ColLyc — plan {{ $paiement->plan->label() }} ({{ $paiement->periode->label() }})</td>
                <td>
                    du {{ $paiement->periode_debut?->format('d/m/Y') }}
                    au {{ $paiement->periode_fin?->format('d/m/Y') }}
                </td>
                <td class="montant">{{ number_format((float) $paiement->montant_fcfa, 0, ',', ' ') }}</td>
            </tr>
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td>Total encaissé</td>
            <td class="valeur">{{ number_format((float) $paiement->montant_fcfa, 0, ',', ' ') }} FCFA</td>
        </tr>
    </table>

    <table class="infos">
        <tr>
            <td class="label">Date de paiement</td>
            <td>{{ $paiement->date_paiement?->format('d/m/Y') }}</td>
            <td class="label">Mode de paiement</td>
            <td>{{ str_replace('_', ' ', ucfirst($paiement->mode_paiement)) }}</td>
        </tr>
        <tr>
            <td class="label">Référence</td>
            <td>{{ $paiement->reference ?: '—' }}</td>
            <td class="label">Enregistré par</td>
            <td>{{ $paiement->enregistrePar?->name ?? 'ColLyc' }}</td>
        </tr>
    </table>

    @if ($paiement->note)
        <div class="note">Observation : {{ $paiement->note }}</div>
    @endif

    <table class="signature">
        <tr>
            <td>
                Le Client
                <div class="zone">&nbsp;</div>
            </td>
            <td>
                Pour ColLyc
                @if ($identite?->signatureDataUri())
                    <img class="signature-img" src="{{ $identite->signatureDataUri() }}" alt="Signature ColLyc"><br>
                @endif
                <div class="zone">&nbsp;</div>
                @if ($identite?->cachetDataUri())
                    <img class="cachet-img" src="{{ $identite->cachetDataUri() }}" alt="Cachet ColLyc">
                @endif
            </td>
        </tr>
    </table>

    <div class="pied">
        Reçu généré par ColLyc le {{ now()->format('d/m/Y à H:i') }} — Ce document atteste du règlement de l'abonnement ci-dessus.
    </div>

</body>
</html>
