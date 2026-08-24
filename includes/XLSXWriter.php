<?php
class XLSXWriter {
    private $data = [];
    private $headers = [];
    
    public function setHeaders($headers) {
        $this->headers = $headers;
    }
    
    public function addHeader($header) {
        $this->headers[] = $header;
    }
    
    public function addRow($row) {
        $this->data[] = $row;
    }
    
    public function download($filename = 'export.xlsx') {
        $zip = new ZipArchive();
        $tmpfile = tempnam(sys_get_temp_dir(), 'xlsx');
        
        if ($zip->open($tmpfile, ZipArchive::CREATE) !== TRUE) {
            die("Cannot create ZIP file");
        }
        
        $zip->addFromString('[Content_Types].xml', $this->getContentTypes());
        $zip->addFromString('_rels/.rels', $this->getRels());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->getWorkbookRels());
        $zip->addFromString('xl/workbook.xml', $this->getWorkbook());
        $zip->addFromString('xl/sharedStrings.xml', $this->getSharedStrings());
        $zip->addFromString('xl/styles.xml', $this->getStyles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->getSheet());
        
        $zip->close();
        
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Content-Length: ' . filesize($tmpfile));
        readfile($tmpfile);
        unlink($tmpfile);
        exit;
    }
    
    private function getContentTypes() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
    <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';
    }
    
    private function getRels() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';
    }
    
    private function getWorkbookRels() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>';
    }
    
    private function getWorkbook() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheets>
        <sheet name="Datos" sheetId="1" r:id="rId1"/>
    </sheets>
</workbook>';
    }
    
    private function getStyles() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <fonts>
        <font><sz val="11"/><name val="Calibri"/></font>
    </fonts>
    <fills>
        <fill><patternFill patternType="none"/></fill>
        <fill><patternFill patternType="gray125"/></fill>
    </fills>
    <borders>
        <border><left/><right/><top/><bottom/><diagonal/></border>
    </borders>
    <cellStyleXfs><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
    <cellXfs>
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyFont="1"><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><fill><patternFill patternType="solid"><fgColor rgb="FF611232"/></patternFill></fill></xf>
    </cellXfs>
</styleSheet>';
    }
    
    private function getColLetter($col) {
        $letter = '';
        while ($col > 0) {
            $col--;
            $letter = chr(65 + ($col % 26)) . $letter;
            $col = intval($col / 26);
        }
        return $letter;
    }
    
    private function getSharedStrings() {
        $strings = [];
        $index = [];
        $count = 0;
        
        foreach($this->headers as $h) {
            $s = (string)$h;
            if(!isset($index[$s])) {
                $index[$s] = $count++;
                $strings[] = $s;
            }
        }
        
        foreach($this->data as $row) {
            foreach($row as $cell) {
                $s = (string)$cell;
                if(!isset($index[$s])) {
                    $index[$s] = $count++;
                    $strings[] = $s;
                }
            }
        }
        
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($strings).'" uniqueCount="'.count($strings).'">';
        
        foreach($strings as $s) {
            $xml .= '<si><t>'.htmlspecialchars($s, ENT_XML1).'</t></si>';
        }
        
        $xml .= '</sst>';
        
        return $xml;
    }
    
    private function getSheet() {
        $strings = [];
        $index = [];
        $count = 0;
        
        foreach($this->headers as $h) {
            $s = (string)$h;
            if(!isset($index[$s])) {
                $index[$s] = $count++;
                $strings[] = $s;
            }
        }
        
        foreach($this->data as $row) {
            foreach($row as $cell) {
                $s = (string)$cell;
                if(!isset($index[$s])) {
                    $index[$s] = $count++;
                    $strings[] = $s;
                }
            }
        }
        
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <sheetData>';
        
        $rowNum = 1;
        
        $xml .= '<row r="'.$rowNum.'">';
            $colNum = 1;
            foreach($this->headers as $h) {
                $s = (string)$h;
                $idx = $index[$s];
                $colLetter = $this->getColLetter($colNum);
                $xml .= '<c r="'.$colLetter.$rowNum.'" t="s" s="1"><v>'.$idx.'</v></c>';
                $colNum++;
            }
            $xml .= '</row>';
            
            $rowNum++;
            foreach($this->data as $row) {
                $xml .= '<row r="'.$rowNum.'">';
                $colNum = 1;
                foreach($row as $cell) {
                    $s = (string)$cell;
                    $idx = $index[$s] ?? '';
                    $colLetter = $this->getColLetter($colNum);
                    $xml .= '<c r="'.$colLetter.$rowNum.'" t="s"><v>'.$idx.'</v></c>';
                    $colNum++;
                }
                $xml .= '</row>';
                $rowNum++;
            }
        
        $xml .= '</sheetData></worksheet>';
        
        return $xml;
    }
}
?>
