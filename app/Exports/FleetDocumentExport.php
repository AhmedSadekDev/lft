<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class FleetDocumentExport implements WithMultipleSheets
{
    public function __construct(private array $document)
    {
    }

    public function sheets(): array
    {
        $sheets = [];
        foreach ($this->document['sections'] as $i => $section) {
            $sheets[] = new FleetSectionSheet($this->document, $section, $i + 1);
        }

        return $sheets;
    }
}
