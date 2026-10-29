<?php

namespace App\Import;

/**
 * Reads cell values from the active sheet of an .xlsx file, with no
 * extensions beyond zlib and SimpleXML (both on by default). It doesn't need
 * PHP's zip extension, which XAMPP often ships disabled.
 *
 * Values come back as stored in the file: strings for text, numeric strings
 * for numbers (unformatted, so "1200" rather than "1,200"), and the cached
 * result for formula cells.
 */
final class XlsxReader
{
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private array $files;

    public function __construct(string $path)
    {
        $this->files = self::unzip($path);
    }

    /**
     * Rows of the active sheet in order, each keyed by column letter:
     * [['A' => 'التخصص', 'B' => ...], ...]. Empty cells are left out.
     */
    public function rows(): array
    {
        $sheet = $this->xml($this->activeSheetPath());
        $strings = $this->sharedStrings();

        $rows = [];
        $nextRow = 1;
        foreach ($sheet->sheetData->row as $row) {
            $rowNumber = isset($row['r']) ? (int) $row['r'] : $nextRow;
            $nextRow = $rowNumber + 1;

            $cells = [];
            foreach ($row->c as $cell) {
                $column = preg_replace('/\d+/', '', (string) $cell['r']);
                $value = self::cellValue($cell, $strings);
                if ($column !== '' && $value !== null) {
                    $cells[$column] = $value;
                }
            }
            $rows[$rowNumber] = $cells;
        }

        ksort($rows);

        return array_values($rows);
    }

    private static function cellValue(\SimpleXMLElement $cell, array $strings): ?string
    {
        return match ((string) $cell['t']) {
            's' => $strings[(int) $cell->v] ?? null,
            'inlineStr' => self::richText($cell->is),
            'b' => isset($cell->v) ? ((string) $cell->v === '1' ? 'TRUE' : 'FALSE') : null,
            default => isset($cell->v) ? (string) $cell->v : null,
        };
    }

    /** Text of an <si>/<is> element: plain <t>, or the <r><t> runs of rich text. */
    private static function richText(\SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function sharedStrings(): array
    {
        if (! isset($this->files['xl/sharedStrings.xml'])) {
            return [];
        }

        $strings = [];
        foreach ($this->xml('xl/sharedStrings.xml')->si as $si) {
            $strings[] = self::richText($si);
        }

        return $strings;
    }

    /** Zip path of the sheet that was open when the file was saved. */
    private function activeSheetPath(): string
    {
        $workbook = $this->xml('xl/workbook.xml');
        $active = (int) ($workbook->bookViews->workbookView['activeTab'] ?? 0);

        $sheets = [];
        foreach ($workbook->sheets->sheet as $sheet) {
            $sheets[] = (string) $sheet->attributes(self::NS_REL)['id'];
        }
        $relationId = $sheets[$active] ?? $sheets[0] ?? throw new \RuntimeException('The workbook has no sheets.');

        foreach ($this->xml('xl/_rels/workbook.xml.rels')->Relationship as $relationship) {
            if ((string) $relationship['Id'] === $relationId) {
                $target = (string) $relationship['Target'];

                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
            }
        }

        throw new \RuntimeException("Sheet relationship $relationId not found.");
    }

    private function xml(string $name): \SimpleXMLElement
    {
        if (! isset($this->files[$name])) {
            throw new \RuntimeException("Not a valid .xlsx file: $name is missing.");
        }

        $xml = simplexml_load_string($this->files[$name], \SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new \RuntimeException("Could not parse $name.");
        }

        return $xml;
    }

    /**
     * Minimal zip reader: walks the central directory and inflates each entry.
     * Enough for .xlsx files (stored or deflated entries, no zip64).
     *
     * @return array<string, string> entry name => contents
     */
    private static function unzip(string $path): array
    {
        $data = file_get_contents($path);
        if ($data === false) {
            throw new \RuntimeException("Could not read $path");
        }

        // End-of-central-directory record, near the end of the file.
        $eocd = strrpos($data, "PK\x05\x06");
        if ($eocd === false) {
            throw new \RuntimeException("$path is not a zip/.xlsx file.");
        }
        $end = unpack('ventries/Vsize/Voffset', $data, $eocd + 10);

        $files = [];
        $pos = $end['offset'];
        for ($i = 0; $i < $end['entries']; $i++) {
            $entry = unpack(
                'Vsig/vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength/vcommentLength/vdisk/vinternal/Vexternal/Voffset',
                $data,
                $pos
            );
            if ($entry['sig'] !== 0x02014b50) {
                throw new \RuntimeException("$path has a corrupt zip directory.");
            }
            $name = substr($data, $pos + 46, $entry['nameLength']);
            $pos += 46 + $entry['nameLength'] + $entry['extraLength'] + $entry['commentLength'];

            // The local header repeats the name and has its own extra field.
            $local = unpack('vnameLength/vextraLength', $data, $entry['offset'] + 26);
            $start = $entry['offset'] + 30 + $local['nameLength'] + $local['extraLength'];
            $raw = substr($data, $start, $entry['compressed']);

            $files[$name] = match ($entry['method']) {
                0 => $raw,
                8 => gzinflate($raw),
                default => throw new \RuntimeException("Unsupported zip compression in $name."),
            };
            if ($files[$name] === false) {
                throw new \RuntimeException("Could not decompress $name.");
            }
        }

        return $files;
    }
}
