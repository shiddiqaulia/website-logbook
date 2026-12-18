<?php
declare(strict_types=1);

// Minimal ZIP writer for XAMPP without ext-zip. Word rejects the extra
// archive metadata emitted by PharData on some Windows installations.
final class ReportPackage {
    private string $directory = '';
    private int $count = 0;

    public function __construct(private $stream) {}

    private function write(string $bytes): void {
        if (fwrite($this->stream, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Gagal menulis dokumen.');
        }
    }

    public function addFromString(string $name, string $data): void {
        $offset = ftell($this->stream);
        $size = strlen($data);
        if ($offset === false || $offset + $size >= 0xffffffff || $this->count >= 65534) {
            throw new RuntimeException('Laporan melebihi batas ZIP.');
        }
        $xml = str_ends_with($name, '.xml') || str_ends_with($name, '.rels');
        $payload = $xml ? gzdeflate($data) : $data;
        // Local and central headers share version, flags, method, time,
        // date, CRC, compressed length, original length and name lengths.
        $fields = pack('vvvvvVVVvv', 20, 0, $xml ? 8 : 0, 0, 33, crc32($data),
            strlen($payload), $size, strlen($name), 0);
        $this->write(pack('V', 0x04034b50).$fields.$name);
        $this->write($payload);
        $this->directory .= pack('Vv', 0x02014b50, 20).$fields.pack('vvvVV', 0, 0, 0, 0, $offset).$name;
        $this->count++;
    }

    public function finish(): void {
        $offset = ftell($this->stream);
        $this->write($this->directory);
        $this->write(pack('VvvvvVVv', 0x06054b50, 0, 0, $this->count, $this->count,
            strlen($this->directory), $offset, 0));
    }
}

function wordEscape(string $value): string {
    $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function wordParagraph(string $value, string $style = '<w:sz w:val="30"/>'): string {
    $runs = [];
    foreach (preg_split('/\R/u', $value) ?: [''] as $line) {
        $runs[] = '<w:t xml:space="preserve">' . wordEscape($line) . '</w:t>';
    }
    return '<w:p><w:pPr><w:spacing w:after="70"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Aptos" w:hAnsi="Aptos"/>' . $style .
        '</w:rPr>' . implode('<w:br/>', $runs) . '</w:r></w:p>';
}

function wordCell(int $width, string $fill, string $content): string {
    return '<w:tc><w:tcPr><w:tcW w:type="dxa" w:w="' . $width . '"/>' .
        '<w:shd w:fill="' . $fill . '"/><w:vAlign w:val="center"/></w:tcPr>' . $content . '</w:tc>';
}

function wordImage(int $id, string $name, int $width, int $height, bool $cover = false): string {
    $scale = $cover ? 12700 : min(2240000 / $width, 1920000 / $height, 9525);
    $width = max(1, (int)round($width * $scale));
    $height = max(1, (int)round($height * $scale));
    $dimensions = "cx=\"$width\" cy=\"$height\"";
    $label = wordEscape($name);
    $start = $cover ? '<wp:anchor distT="0" distB="0" distL="0" distR="0" simplePos="0" relativeHeight="0" behindDoc="1" locked="1" layoutInCell="1" allowOverlap="1">
        <wp:simplePos x="0" y="0"/><wp:positionH relativeFrom="page"><wp:posOffset>0</wp:posOffset></wp:positionH>
        <wp:positionV relativeFrom="page"><wp:posOffset>0</wp:posOffset></wp:positionV>' : '<wp:inline>';
    $wrap = $cover ? '<wp:wrapNone/>' : '';
    $end = $cover ? '</wp:anchor>' : '</wp:inline>';
    return <<<XML
<w:r><w:drawing>
$start<wp:extent $dimensions/>$wrap<wp:docPr id="$id" name="$label" descr="$label"/>
<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">
<pic:pic><pic:nvPicPr><pic:cNvPr id="$id" name="$label"/><pic:cNvPicPr/></pic:nvPicPr>
<pic:blipFill><a:blip r:embed="rId$id"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>
<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext $dimensions/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>
</pic:pic></a:graphicData></a:graphic>$end</w:drawing></w:r>
XML;
}

function wordHeading(string $title, int $size, bool $newPage = false, bool $italic = false, int $before = 0, bool $center = false): string {
    $break = $newPage ? '<w:pageBreakBefore/>' : '';
    $align = $center ? '<w:jc w:val="center"/>' : '';
    $emphasis = $italic ? '<w:i/>' : '';
    return '<w:p><w:pPr>' . $break . '<w:spacing w:before="'.$before.'" w:after="0"/>' . $align .
        '</w:pPr><w:r><w:rPr><w:rFonts w:ascii="Aptos" w:hAnsi="Aptos"/><w:b/>' . $emphasis .
        '<w:color w:val="104F9E"/><w:sz w:val="'.$size.'"/></w:rPr><w:t>' . wordEscape($title) . '</w:t></w:r></w:p>';
}

function wordSummary(string $period, string $english, array $summary): string {
    if (!$summary) {
        return wordHeading('TERIMAKASIH', 124, true, false, 4150, true)
            . wordHeading('THANK YOU', 124, false, true, 0, true);
    }
    $size = '<w:sz w:val="41"/>';
    $xml = wordHeading('Ringkasan Bulanan – '.$period, 75, true, false, 460)
        . wordHeading('Monthly Summary – '.$english, 75, false, true)
        . wordParagraph("Berikut ringkasan kegiatan Unit Enterprise IT selama $period.", $size)
        . wordParagraph("The following summarizes the Enterprise IT Unit’s activities in $english.", '<w:i/>'.$size);
    foreach ($summary as $i => $section) {
        $xml .= wordParagraph(($i+1).'. '.$section['title'].' | '.$section['titleEn'], '<w:b/>'.$size)
            . wordParagraph($section['id'], $size)
            . wordParagraph($section['en'], '<w:i/>'.$size);
    }
    return $xml . wordHeading('TERIMAKASIH', 124, true, false, 4150, true)
        . wordHeading('THANK YOU', 124, false, true, 0, true);
}

function wordFrame(ReportPackage $archive, string $english): string {
    $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $stripe = '<w:tbl><w:tblPr><w:tblW w:w="28800" w:type="dxa"/><w:tblInd w:w="-1280" w:type="dxa"/><w:tblLayout w:type="fixed"/></w:tblPr>'
        . '<w:tblGrid><w:gridCol w:w="22900"/><w:gridCol w:w="3240"/><w:gridCol w:w="2660"/></w:tblGrid>'
        . '<w:tr><w:trPr><w:trHeight w:val="200" w:hRule="exact"/></w:trPr>';
    foreach ([22900=>'00A1E4',3240=>'FFD000',2660=>'FF5300'] as $width=>$color) {
        $stripe .= wordCell($width,$color,'<w:p/>');
    }
    $archive->addFromString('word/header.xml','<?xml version="1.0" encoding="UTF-8"?><w:hdr xmlns:w="'.$ns.'">'.$stripe.'</w:tr></w:tbl>'
        . wordParagraph('PT ANGKASA PURA AVIASI  |  ENTERPRISE IT MONTHLY REPORT','<w:b/><w:color w:val="51647B"/><w:sz w:val="24"/>').'</w:hdr>');
    $label = 'INTERNAL REPORT  •  '.strtoupper($english);
    $archive->addFromString('word/footer.xml', <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<w:ftr xmlns:w="$ns"><w:p><w:pPr>
<w:pBdr><w:top w:val="single" w:sz="6" w:space="5" w:color="ACC4DC"/></w:pBdr>
<w:tabs><w:tab w:val="right" w:pos="26240"/></w:tabs><w:spacing w:after="0"/></w:pPr>
<w:r><w:rPr><w:rFonts w:ascii="Aptos"/><w:b/><w:color w:val="51647B"/><w:sz w:val="21"/></w:rPr><w:t>$label</w:t><w:tab/></w:r>
<w:fldSimple w:instr='PAGE \# "00"'><w:r><w:rPr><w:b/><w:color w:val="104F9E"/></w:rPr><w:t>02</w:t></w:r></w:fldSimple>
</w:p></w:ftr>
XML);
    $archive->addFromString('word/media/cover.png', file_get_contents(__DIR__.'/storage/monthly-cover.png'));
    return '<Relationship Id="rIdHeader" Type="'.$rel.'/header" Target="header.xml"/>'
        . '<Relationship Id="rIdFooter" Type="'.$rel.'/footer" Target="footer.xml"/>'
        . '<Relationship Id="rId1" Type="'.$rel.'/image" Target="media/cover.png"/>';
}

function manualWordSection(string $heading, string $english, string $id, string $en): string {
    return wordHeading($heading.' / '.$english, 44, false, false, 320)
        .wordParagraph($id, '<w:sz w:val="29"/>')
        .wordParagraph($en, '<w:i/><w:sz w:val="29"/>');
}

function downloadReport(PDO $db, array $entries, string $month, string $monthName, string $scope, array $summary = [], array $manual = []): never {
    $stream = tmpfile();
    if ($stream === false) { http_response_code(500); exit('Laporan gagal dibuat.'); }
    $imageId = 1;
    $english = (new DateTimeImmutable($month.'-01'))->format('F Y');
    try {
        $archive = new ReportPackage($stream);
        $relations = wordFrame($archive, $english);
        $word = '<w:p><w:pPr><w:spacing w:after="0" w:line="7020" w:lineRule="exact"/></w:pPr>'
            . wordImage(1, 'Monthly Report Enterprise IT', 1440, 810, true) . '</w:p>'
            . '<w:p><w:pPr><w:ind w:left="8560"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Aptos"/><w:b/>'
            . '<w:color w:val="104F9E"/><w:sz w:val="75"/></w:rPr><w:t>'.$english.' Period</w:t></w:r></w:p>'
            . ($manual ? wordHeading(strtoupper($manual['company']), 50, true)
                . wordHeading('LAPORAN BULANAN / MONTHLY REPORT', 62)
                . wordParagraph($manual['unit'].' — '.$monthName)
                . wordParagraph('Tim Pelaksana / IT Support Team:'."\n".$manual['team'])
                . manualWordSection('1. PENDAHULUAN','INTRODUCTION',$manual['introduction'],$manual['introduction_en'])
                . manualWordSection('2. TUJUAN','OBJECTIVES',$manual['objectives'],$manual['objectives_en'])
                . manualWordSection('3. RUANG LINGKUP','SCOPE OF WORK',$manual['scope'],$manual['scope_en'])
                . wordHeading('4. REALISASI KEGIATAN / ACTIVITY REALIZATION', 55, true)
                : wordHeading('Daily Activity Log', 75, true));
        $imageQuery = $db->prepare('SELECT name, mime, data FROM evidence WHERE activity_id=? ORDER BY id');
        $rows = reportEntries($entries, $scope);
        $widths = [3000,3200,12300,7740];
        $word .= '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($widths) . '" w:type="dxa"/><w:tblBorders>' .
            '<w:top w:val="single" w:sz="4" w:color="111111"/><w:left w:val="single" w:sz="4" w:color="111111"/>' .
            '<w:bottom w:val="single" w:sz="4" w:color="111111"/><w:right w:val="single" w:sz="4" w:color="111111"/>' .
            '<w:insideH w:val="single" w:sz="4" w:color="111111"/><w:insideV w:val="single" w:sz="4" w:color="111111"/>' .
            '</w:tblBorders><w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="95" w:type="dxa"/>' .
            '<w:left w:w="120" w:type="dxa"/><w:bottom w:w="95" w:type="dxa"/><w:right w:w="120" w:type="dxa"/>' .
            '</w:tblCellMar></w:tblPr><w:tblGrid>';
        foreach ($widths as $width) $word .= '<w:gridCol w:w="' . $width . '"/>';
        $word .= '</w:tblGrid><w:tr><w:trPr><w:tblHeader/></w:trPr>';
        foreach (['Date', 'Jenis Laporan', 'Activity Details', 'Lampiran'] as $column => $heading) {
            $word .= wordCell($widths[$column], '174D87', wordParagraph($heading, '<w:b/><w:color w:val="FFFFFF"/><w:sz w:val="32"/>'));
        }
        $word .= '</w:tr>';
        if (!$rows) {
            $word .= '<w:tr>'.wordCell($widths[0],'FFFFFF',wordParagraph(''))
                . wordCell($widths[1],'FFFFFF',wordParagraph(''))
                . wordCell($widths[2],'FFFFFF',wordParagraph('Belum ada kegiatan pada periode ini.'))
                . wordCell($widths[3],'FFFFFF',wordParagraph('')).'</w:tr>';
        }
        $numbers = [];
        $index = 0;
        foreach ($rows as $row) {
            $date = $row['date'];
            $numbers[$date] = ($numbers[$date] ?? 0) + 1;
            $fill = $index++ % 2 ? 'EFF4F9' : 'FFFFFF';
            $label = (new DateTimeImmutable($date))->format('l, j F Y');
            $pictures = '';
            $detail = trim($row['details']);
            $details = wordParagraph($numbers[$date].'. '.($detail !== '' ? $detail : $row['title']));
            if ($row['english'] !== '') $details .= wordParagraph($row['english'], '<w:i/><w:sz w:val="30"/>');
            $imageQuery->execute([$row['id']]);
            while ($image = $imageQuery->fetch(PDO::FETCH_ASSOC)) {
                $size = @getimagesizefromstring($image['data']);
                if (!$size) continue;
                $imageId++;
                $media = 'media/image'.$imageId.'.'.IMAGE_TYPES[$image['mime']];
                $archive->addFromString('word/'.$media, $image['data']);
                $relations .= '<Relationship Id="rId'.$imageId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="'.$media.'"/>';
                $pictures .= wordImage($imageId, $image['name'], $size[0], $size[1]).'<w:r><w:t xml:space="preserve"> </w:t></w:r>';
            }
            $word .= '<w:tr><w:trPr><w:trHeight w:val="2200" w:hRule="atLeast"/></w:trPr>'
                . wordCell($widths[0],$fill,wordParagraph($label,'<w:sz w:val="24"/>'))
                . wordCell($widths[1],$fill,wordParagraph(CATEGORIES[$row['category']],'<w:sz w:val="28"/>'))
                . wordCell($widths[2],$fill,$details)
                . wordCell($widths[3],$fill,'<w:p>'.$pictures.'</w:p>').'</w:tr>';
        }
        $word .= '</w:tbl>'.($manual
            ? manualWordSection('5. PENUTUP','CLOSING',$manual['closing'],$manual['closing_en'])
                .wordHeading('PENGESAHAN / APPROVAL', 42, false, false, 380)
                .wordParagraph('Dibuat oleh / Prepared by: '.$manual['prepared']."\n".'Diperiksa oleh / Reviewed by: '.$manual['reviewed']."\n".'Mengetahui / Acknowledged by: '.$manual['acknowledged'])
            : wordSummary($monthName,$english,$summary));
        $archive->addFromString('word/document.xml', <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
<w:body>$word<w:sectPr>
<w:headerReference w:type="default" r:id="rIdHeader"/><w:footerReference w:type="default" r:id="rIdFooter"/>
<w:pgSz w:w="28800" w:h="16200" w:orient="landscape"/>
<w:pgMar w:top="960" w:right="1280" w:bottom="1090" w:left="1280" w:header="0" w:footer="520" w:gutter="0"/>
<w:titlePg/></w:sectPr></w:body></w:document>
XML);
        $archive->addFromString('[Content_Types].xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Default Extension="jpg" ContentType="image/jpeg"/>
<Default Extension="png" ContentType="image/png"/>
<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
<Override PartName="/word/header.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>
<Override PartName="/word/footer.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>
</Types>
XML);
        $archive->addFromString('_rels/.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>
XML);
        $archive->addFromString('word/_rels/document.xml.rels',
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relations . '</Relationships>');
        $archive->finish();
        $length = ftell($stream);
        rewind($stream);
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="logbook-' . $month . '-' . $scope . '.docx"');
        header('Content-Length: ' . $length);
        header('Cache-Control: private, no-store');
        fpassthru($stream);
    } catch (Throwable $exception) {
        error_log((string)$exception);
        http_response_code(500);
        echo 'Laporan gagal dibuat. Coba lagi.';
    } finally {
        fclose($stream);
    }
    exit;
}
