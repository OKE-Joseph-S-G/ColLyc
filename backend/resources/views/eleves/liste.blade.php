<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Liste des élèves</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        p { margin: 0 0 12px; color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #1d4ed8; color: #ffffff; text-align: left; padding: 6px 8px; font-size: 10px; }
        td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        tr:nth-child(even) { background: #f9fafb; }
    </style>
</head>
<body>
    <h1>Liste des élèves</h1>
    <p>{{ now()->format('d/m/Y H:i') }} — {{ $eleves->count() }} élève(s)</p>

    <table>
        <thead>
            <tr>
                <th>Matricule</th>
                <th>Nom</th>
                <th>Prénoms</th>
                <th>Sexe</th>
                <th>Né(e) le</th>
                <th>Classe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($eleves as $eleve)
                <tr>
                    <td>{{ $eleve->matricule }}</td>
                    <td>{{ $eleve->nom }}</td>
                    <td>{{ $eleve->prenoms }}</td>
                    <td>{{ $eleve->sexe?->value }}</td>
                    <td>{{ $eleve->date_naissance?->format('d/m/Y') }}</td>
                    <td>{{ $eleve->inscriptions->sortByDesc('date_inscription')->first()?->classe?->nom }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>