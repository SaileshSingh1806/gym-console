<?php

namespace App\Services;

use ZipArchive;

class FinanceWorkbook
{
    private function escape($text): string
    {
        return htmlspecialchars((string)$text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    public function download(array $sheets, string $gym, string $branch, string $from, string $to)
    {
        $file = tempnam(sys_get_temp_dir(),'register');
        $zip = new ZipArchive();
        abort_unless($zip->open($file,ZipArchive::OVERWRITE) === true,500);
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $zip->addFromString('_rels/.rels',$rels.'<Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $book = '<workbook xmlns="'.$main.'" xmlns:r="'.$rel.'"><sheets>';
        $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
        $i = 0;
        $sheets['Notes'] = [['Basis of preparation'],array_map(fn ($note)=>[$note],FinanceRegister::NOTES)];
        foreach ($sheets as $name=>[$columns,$rows]) {
            ++$i;
            $book .= '<sheet name="'.$this->escape($name).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
            $path = 'worksheets/sheet'.$i.'.xml';
            $rels .= '<Relationship Id="rId'.$i.'" Type="'.$rel.'/worksheet" Target="'.$path.'"/>';
            $types .= '<Override PartName="/xl/'.$path.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $xml = '<worksheet xmlns="'.$main.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="3" topLeftCell="A4" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="'.($name==='Notes'?160:42).'" customWidth="1"/><col min="2" max="12" width="23" customWidth="1"/></cols><sheetData>';
            foreach (array_merge([[$gym,$branch],[$from.' to '.$to,'INR'],$columns],$rows) as $row) {
                $xml .= '<row>';
                foreach ($row as $cell) {
                    $xml .= is_float($cell) || is_int($cell)
                        ? '<c><v>'.$cell.'</v></c>'
                        : '<c t="inlineStr"><is><t xml:space="preserve">'.$this->escape($cell).'</t></is></c>';
                }
                $xml .= '</row>';
            }
            $xml .= '</sheetData><autoFilter ref="A3:'.chr(64+count($columns)).(3+count($rows)).'"/></worksheet>';
            $zip->addFromString('xl/'.$path,$xml);
        }
        $zip->addFromString('xl/workbook.xml',$book.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels',$rels.'</Relationships>');
        $zip->addFromString('[Content_Types].xml',$types.'</Types>');
        abort_unless($zip->close(),500);
        return response()->download($file,"Finance-$from-$to.xlsx",['Cache-Control'=>'private, no-store'])->deleteFileAfterSend();
    }
}
