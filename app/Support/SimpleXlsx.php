<?php

namespace App\Support;

use RuntimeException;

/**
 * A tiny .xlsx reader/writer for flat data sheets (headers + rows of text and numbers).
 * It exists so the shipping-rate import/export needs no extra composer package — only
 * PHP's own zip + xml extensions. Formulas, styles and merged cells are not interpreted:
 * a formula cell yields the value Excel last calculated for it.
 */
class SimpleXlsx
{
    const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public static function available(): bool
    {
        return class_exists('ZipArchive') && class_exists('XMLReader') && function_exists('simplexml_load_string');
    }

    /**
     * @return array<string,array<int,array<int,mixed>>>  sheet name => rows (each row a 0-indexed list of cells)
     */
    public static function read(string $path): array
    {
        if (! self::available()) {
            throw new RuntimeException('This server cannot read .xlsx files (PHP zip/xml extensions missing). Please upload a CSV instead.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Could not open the file as an Excel workbook (.xlsx).');
        }

        try {
            $workbook = $zip->getFromName('xl/workbook.xml');
            if ($workbook === false) {
                throw new RuntimeException('This does not look like an .xlsx workbook.');
            }

            $shared = self::sharedStrings($zip);
            $targets = self::sheetTargets($zip, $workbook);
            $sheets = [];

            foreach ($targets as $name => $target) {
                $xml = $zip->getFromName($target);
                if ($xml === false) {
                    continue;
                }
                $sheets[$name] = self::readSheet($xml, $shared);
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param array<string,array<int,array<int,mixed>>> $sheets sheet name => rows
     * @param array<string,array<int>> $boldRows sheet name => row numbers (0-indexed) to show bold
     */
    public static function write(string $path, array $sheets, array $boldRows = []): void
    {
        if (! self::available()) {
            throw new RuntimeException('This server cannot create .xlsx files (PHP zip extension missing).');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the workbook file.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $sheetXml = '';
        $relXml = '';
        $i = 0;

        foreach ($sheets as $name => $rows) {
            $i++;
            $contentTypes .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetXml .= '<sheet name="'.self::esc(self::sheetName($name, $i)).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
            $relXml .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
            $zip->addFromString('xl/worksheets/sheet'.$i.'.xml', self::sheetXml($rows, $boldRows[$name] ?? []));
        }
        $relXml .= '<Relationship Id="rId'.($i + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $contentTypes .= '</Types>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="'.self::NS_MAIN.'" xmlns:r="'.self::NS_REL.'"><sheets>'.$sheetXml.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relXml.'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="'.self::NS_MAIN.'">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>');

        $zip->close();
    }

    // ------------------------------------------------------------------ reading

    private static function sharedStrings(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $doc = simplexml_load_string(self::stripNamespaces($xml), 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        $strings = [];
        if ($doc) {
            foreach ($doc->si as $si) {
                $text = '';
                if (isset($si->t)) {
                    $text = (string) $si->t;
                } else {
                    foreach ($si->r as $run) {
                        $text .= (string) $run->t;
                    }
                }
                $strings[] = $text;
            }
        }

        return $strings;
    }

    /** @return array<string,string> sheet name => path inside the zip, in workbook order */
    private static function sheetTargets(\ZipArchive $zip, string $workbookXml): array
    {
        $rels = [];
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($relsXml !== false && ($doc = simplexml_load_string(self::stripNamespaces($relsXml), 'SimpleXMLElement', LIBXML_NONET))) {
            foreach ($doc->Relationship as $rel) {
                $target = (string) $rel['Target'];
                $rels[(string) $rel['Id']] = ltrim(strpos($target, '/') === 0 ? $target : 'xl/'.$target, '/');
            }
        }

        $doc = simplexml_load_string($workbookXml, 'SimpleXMLElement', LIBXML_NONET);
        $targets = [];
        if ($doc) {
            $doc->registerXPathNamespace('m', self::NS_MAIN);
            foreach ($doc->xpath('//m:sheets/m:sheet') ?: [] as $sheet) {
                $id = (string) $sheet->attributes(self::NS_REL)['id'];
                if (isset($rels[$id])) {
                    $targets[(string) $sheet['name']] = $rels[$id];
                }
            }
        }

        if (! $targets) {
            // Very plain files: fall back to the conventional first sheet.
            $targets['Sheet1'] = 'xl/worksheets/sheet1.xml';
        }

        return $targets;
    }

    private static function readSheet(string $xml, array $shared): array
    {
        $reader = new \XMLReader();
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_PARSEHUGE);
        $rows = [];

        while ($reader->read()) {
            if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }

            $rowXml = self::stripNamespaces($reader->readOuterXml());
            $row = simplexml_load_string($rowXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_PARSEHUGE);
            if (! $row) {
                continue;
            }

            $cells = [];
            $next = 0;
            foreach ($row->c as $c) {
                $index = isset($c['r']) ? self::columnIndex((string) $c['r']) : $next;
                $next = $index + 1;
                $cells[$index] = self::cellValue($c, $shared);
            }

            $line = [];
            if ($cells) {
                $max = max(array_keys($cells));
                for ($i = 0; $i <= $max; $i++) {
                    $line[] = $cells[$i] ?? null;
                }
            }

            $rowNumber = isset($row['r']) ? (int) $row['r'] : count($rows) + 1;
            while (count($rows) + 1 < $rowNumber) { // keep blank rows so reported row numbers match Excel's
                $rows[] = [];
            }
            $rows[] = $line;
        }
        $reader->close();

        return $rows;
    }

    private static function cellValue(\SimpleXMLElement $c, array $shared)
    {
        $type = (string) $c['t'];

        if ($type === 'inlineStr') {
            if (isset($c->is->t)) {
                return (string) $c->is->t;
            }
            $text = '';
            foreach ($c->is->r ?? [] as $run) {
                $text .= (string) $run->t;
            }

            return $text;
        }

        if (! isset($c->v)) {
            return null;
        }
        $v = (string) $c->v;

        switch ($type) {
            case 's':
                return $shared[(int) $v] ?? null;
            case 'str':
            case 'd':
                return $v;
            case 'b':
                return $v === '1';
            case 'e':
                return null;
            default:
                if ($v === '') {
                    return null;
                }
                if (! is_numeric($v)) {
                    return $v;
                }
                $n = $v + 0;

                return is_float($n) && floor($n) == $n && abs($n) < 1e15 ? (int) $n : $n;
        }
    }

    private static function columnIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Za-z]/', '', $ref);
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return max(0, $n - 1);
    }

    private static function stripNamespaces(string $xml): string
    {
        return preg_replace('/\sxmlns(:\w+)?="[^"]*"/', '', $xml);
    }

    // ------------------------------------------------------------------ writing

    private static function sheetXml(array $rows, array $boldRows): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="'.self::NS_MAIN.'"><sheetData>';
        $bold = array_flip($boldRows);

        foreach (array_values($rows) as $r => $row) {
            $out .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $ref = self::columnName($c).($r + 1);
                $style = isset($bold[$r]) ? ' s="1"' : '';
                if (is_int($value) || is_float($value)) {
                    $out .= '<c r="'.$ref.'"'.$style.'><v>'.$value.'</v></c>';
                } else {
                    $out .= '<c r="'.$ref.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.self::esc((string) $value).'</t></is></c>';
                }
            }
            $out .= '</row>';
        }

        return $out.'</sheetData></worksheet>';
    }

    private static function columnName(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    private static function sheetName(string $name, int $i): string
    {
        $name = trim(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $name));

        return mb_substr($name !== '' ? $name : 'Sheet'.$i, 0, 31);
    }

    private static function esc(string $s): string
    {
        // Drop control characters XML 1.0 cannot carry, then escape.
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s);

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
