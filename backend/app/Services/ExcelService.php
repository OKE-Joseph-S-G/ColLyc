<?php

namespace App\Services;

use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use ZipArchive;

final class ExcelService
{
    /**
     * Génère un vrai fichier .xlsx (Open XML) sans dépendance externe.
     *
     * @param  list<string>  $entetes
     * @param  Collection<int, array<int|float|string|null>>|iterable  $lignes
     */
    public function depuisDonnees(string $nomFichier, string $nomFeuille, array $entetes, iterable $lignes): Response
    {
        $xml = $this->construireFeuille($nomFeuille, $entetes, collect($lignes));
        $contenu = $this->zip($nomFeuille, $xml);

        return response($contenu, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$nomFichier}\"",
        ]);
    }

    /**
     * @param  list<string>  $entetes
     */
    private function construireFeuille(string $nomFeuille, array $entetes, Collection $lignes): string
    {
        $colonnes = $this->colonnes(max(count($entetes), $lignes->max(fn ($l) => is_array($l) ? count((array) $l) : 0)));
        $contenu = '<sheetData>';

        // Ligne d'en-têtes (gras)
        $contenu .= '<row r="1">';
        foreach ($entetes as $index => $entete) {
            $ref = $colonnes[$index].'1';
            $contenu .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string) $entete, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
        }
        $contenu .= '</row>';

        $ligneIndex = 2;
        foreach ($lignes as $ligne) {
            $debut = $colonnes[0].$ligneIndex;
            $fin = $colonnes[max(0, count((array) $ligne) - 1)].$ligneIndex;
            $contenu .= '<row r="'.$ligneIndex.'" spans="'.'1:'.max(1, count((array) $ligne)).'">';

            foreach (array_values((array) $ligne) as $index => $cellule) {
                $ref = $colonnes[$index].$ligneIndex;

                if ($cellule === null || $cellule === '') {
                    continue;
                }

                if (is_int($cellule) || is_float($cellule)) {
                    $contenu .= '<c r="'.$ref.'"><v>'.$cellule.'</v></c>';
                } else {
                    $contenu .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string) $cellule, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
                }
            }

            $contenu .= '</row>';
            $ligneIndex++;
        }

        $contenu .= '</sheetData>';

        $nom = htmlspecialchars($nomFeuille, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<dimension ref="A1:'.$colonnes[max(0, count($entetes) - 1)].($ligneIndex - 1).'"/>'
            .$contenu
            .'</worksheet>';
    }

    private function zip(string $nomFeuille, string $feuilleXml): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');

        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.htmlspecialchars($nomFeuille, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/worksheets/sheet1.xml', $feuilleXml);

        $zip->addFromString('xl/styles.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0"/><xf fontId="1" applyFont="1"/></cellXfs>'
            .'</styleSheet>');

        $zip->close();

        $contenu = file_get_contents($tmp) ?: '';
        @unlink($tmp);

        return $contenu;
    }

    /** Références de colonnes A, B, ..., Z, AA, AB... */
    private function colonnes(int $n): array
    {
        $colonnes = [];
        for ($i = 0; $i < max($n, 1); $i++) {
            $nom = '';
            $numero = $i;
            do {
                $nom = chr(65 + ($numero % 26)).$nom;
                $numero = intdiv($numero, 26) - 1;
            } while ($numero >= 0);
            $colonnes[] = $nom;
        }

        return $colonnes;
    }
}
