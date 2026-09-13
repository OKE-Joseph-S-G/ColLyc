<x-mail::message>
<table width="100%" cellpadding="0" cellspacing="0" style="background: linear-gradient(135deg, #059669 0%, #0d9488 100%); border-radius: 16px; padding: 20px 24px; margin-bottom: 24px;">
    <tr>
        <td style="color: #ffffff; font-size: 22px; font-weight: 800; line-height: 1.2;">
            ColLyc<span style="color: #fbbf24;">.</span>
        </td>
        <td align="right" style="color: #a7f3d0; font-size: 12px; line-height: 1.4;">
            {{ $etablissement?->nom ?? config('app.name') }}<br>
            {{ $etablissement?->ville ?? '' }}
        </td>
    </tr>
</table>

@if (! empty($destinataire))
**Bonjour {{ $destinataire }}**,<br><br>
@endif

# {{ $titre }}

{{ $message }}

@unless (empty($details))
<x-mail::panel>
@foreach ($details as $cle => $valeur)
- **{{ $cle }} :** {{ $valeur }}
@endforeach
</x-mail::panel>
@endunless

<x-mail::button :url="config('app.frontend_url')">
Ouvrir mon espace ColLyc
</x-mail::button>

À bientôt,<br>
L'équipe **{{ $etablissement?->nom ?? config('app.name') }}**

<hr style="border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;">

<small style="color: #64748b; line-height: 1.5;">
@if ($etablissement?->adresse)
{{ $etablissement->adresse }}<br>
@endif
@if ($etablissement?->telephone)
📞 {{ $etablissement->telephone }} — 
@endif
@if ($etablissement?->email)
✉️ {{ $etablissement->email }}<br>
@endif
Ceci est un message automatique envoyé par ColLyc. Merci de ne pas y répondre.
</small>
</x-mail::message>