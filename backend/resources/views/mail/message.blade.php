<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ColLyc — {{ $sujet }}</title>
</head>
<body style="margin:0; padding:0; background:#f1f5f9; font-family:'Segoe UI', Arial, sans-serif; color:#1e293b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9; padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px; width:100%; background:#ffffff; border-radius:20px; overflow:hidden; box-shadow:0 12px 32px rgba(2,44,34,.10);">
                    {{-- Bandeau --}}
                    <tr>
                        <td style="background:linear-gradient(120deg,#059669,#0d9488); padding:28px 36px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td>
                                        <div style="color:#ffffff; font-size:22px; font-weight:800; letter-spacing:.5px;">ColLyc<span style="color:#a7f3d0;">.</span></div>
                                        <div style="color:#d1fae5; font-size:12px; font-weight:600; margin-top:2px;">{{ $etablissement?->nom ?? 'Scolarité Bénin' }}</div>
                                    </td>
                                    <td align="right">
                                        <div style="color:#ecfdf5; font-size:11px; font-weight:700; background:rgba(255,255,255,.15); border:1px solid rgba(255,255,255,.25); padding:5px 12px; border-radius:999px; display:inline-block;">Communication officielle</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Corps --}}
                    <tr>
                        <td style="padding:32px 36px;">
                            <h1 style="margin:0 0 6px; font-size:18px; color:#0f172a;">{{ $sujet }}</h1>
                            <p style="margin:0 0 20px; color:#94a3b8; font-size:13px;">
                                Destinée aux parents / tuteurs de <strong style="color:#475569">{{ $eleve->prenoms }} {{ $eleve->nom }}</strong>
                                (Matricule {{ $eleve->matricule }})
                            </p>

                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; padding:18px 20px; white-space:pre-line; font-size:14px; line-height:1.7;">
                                {{ $contenu }}
                            </div>

                            <p style="margin:24px 0 0; color:#64748b; font-size:13px; line-height:1.7;">
                                Pour toute question, contactez l'administration de l'établissement.
                            </p>
                        </td>
                    </tr>

                    {{-- Pied --}}
                    <tr>
                        <td style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:22px 36px; text-align:center;">
                            <p style="margin:0; color:#64748b; font-size:12px;">
                                {{ $etablissement?->nom ?? 'Établissement ColLyc' }} ·
                                {{ $etablissement?->adresse ?? '' }}<br>
                                @if($etablissement?->telephone) Tél : {{ $etablissement->telephone }} @endif
                                @if($etablissement?->email) · {{ $etablissement->email }} @endif
                            </p>
                            <p style="margin:10px 0 0; color:#94a3b8; font-size:11px;">Ce message vous est adressé automatiquement via l'espace ColLyc.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>