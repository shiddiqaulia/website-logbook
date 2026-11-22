<?php
declare(strict_types=1);

function wordEscape(string $value): string {
    $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function wordParagraph(string $value, string $style = ''): string {
    $runs = [];
    foreach (preg_split('/\R/u', $value) ?: [''] as $line) {
        $runs[] = '<w:t xml:space="preserve">' . wordEscape($line) . '</w:t>';
    }
    return '<w:p><w:pPr><w:spacing w:after="70"/></w:pPr><w:r><w:rPr>' . $style .
        '</w:rPr>' . implode('<w:br/>', $runs) . '</w:r></w:p>';
}

function wordCell(int $width, string $fill, string $content, string $merge = ''): string {
    return '<w:tc><w:tcPr><w:tcW w:type="dxa" w:w="' . $width . '"/>' . $merge .
        '<w:shd w:fill="' . $fill . '"/><w:vAlign w:val="center"/></w:tcPr>' . $content . '</w:tc>';
}

function wordImage(int $id, string $name, int $width, int $height): string {
    $scale = min(2880000 / $width, 990000 / $height, 9525);
    $width = max(1, (int)round($width * $scale));
    $height = max(1, (int)round($height * $scale));
    $dimensions = "cx=\"$width\" cy=\"$height\"";
    $label = wordEscape($name);
    return <<<XML
<w:p><w:pPr><w:spacing w:after="70"/></w:pPr><w:r><w:drawing>
<wp:inline><wp:extent $dimensions/><wp:docPr id="$id" name="$label" descr="$label"/>
<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">
<pic:pic><pic:nvPicPr><pic:cNvPr id="$id" name="$label"/><pic:cNvPicPr/></pic:nvPicPr>
<pic:blipFill><a:blip r:embed="rId$id"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>
<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext $dimensions/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>
</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>
XML;
}

function downloadReport(PDO $db, array $entries, string $month, string $monthName, string $scope): never {
    $base = tempnam(sys_get_temp_dir(), 'logbook-');
    if ($base === false) { http_response_code(500); exit('Laporan gagal dibuat.'); }
    $path = $base . '.zip';
    $imageId = 0;
    $relations = '';
    $word = wordParagraph('MONTHLY REPORT', '<w:b/><w:color w:val="174D87"/><w:sz w:val="42"/>') .
        wordParagraph($monthName, '<w:color w:val="465D77"/><w:sz w:val="26"/>');
    try {
        $archive = new PharData($path);
        $imageQuery = $db->prepare('SELECT name, mime, data FROM evidence WHERE activity_id=? ORDER BY id');
        $rows = reportEntries($entries, $scope);
        $widths = [1800, 2600, 6600, 4800];
        if ($scope !== 'all') {
            $word .= wordParagraph(CATEGORIES[$scope], '<w:b/><w:color w:val="174D87"/><w:sz w:val="28"/>');
        }
        $word .= '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($widths) . '" w:type="dxa"/><w:tblBorders>' .
            '<w:top w:val="single" w:sz="4" w:color="9FB1C5"/><w:left w:val="single" w:sz="4" w:color="9FB1C5"/>' .
            '<w:bottom w:val="single" w:sz="4" w:color="9FB1C5"/><w:right w:val="single" w:sz="4" w:color="9FB1C5"/>' .
            '<w:insideH w:val="single" w:sz="4" w:color="9FB1C5"/><w:insideV w:val="single" w:sz="4" w:color="9FB1C5"/>' .
            '</w:tblBorders><w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="95" w:type="dxa"/>' .
            '<w:left w:w="120" w:type="dxa"/><w:bottom w:w="95" w:type="dxa"/><w:right w:w="120" w:type="dxa"/>' .
            '</w:tblCellMar></w:tblPr><w:tblGrid>';
        foreach ($widths as $width) $word .= '<w:gridCol w:w="' . $width . '"/>';
        $word .= '</w:tblGrid><w:tr><w:trPr><w:tblHeader/></w:trPr>';
        foreach (['Date', 'Jenis Laporan', 'Activity Details', 'Lampiran'] as $column => $heading) {
            $word .= wordCell($widths[$column], '174D87', wordParagraph($heading, '<w:b/><w:color w:val="FFFFFF"/>'));
        }
        $word .= '</w:tr>';
        if (!$rows) {
            $word .= '<w:tr>' . wordCell($widths[0], 'FFFFFF', wordParagraph('')) .
                wordCell($widths[1], 'FFFFFF', wordParagraph('')) .
                wordCell($widths[2], 'FFFFFF', wordParagraph('Belum ada kegiatan pada periode ini.')) .
                wordCell($widths[3], 'FFFFFF', wordParagraph('')) . '</w:tr>';
        }
        $previous = null;
        $day = 0;
        $number = 0;
        foreach ($rows as $index => $row) {
            $first = $row['date'] !== $previous;
            if ($first) { $day++; $number = 0; }
            $number++;
            $fill = $day % 2 ? 'FFFFFF' : 'EFF4F9';
            $nextSame = ($rows[$index + 1]['date'] ?? null) === $row['date'];
            $merge = !$first ? '<w:vMerge/>' : ($nextSame ? '<w:vMerge w:val="restart"/>' : '');
            $date = $first ? (new DateTimeImmutable($row['date']))->format('l, j F Y') : '';
            $details = wordParagraph($number . '. ' . $row['title'], '<w:b/>') . wordParagraph($row['details']);
            if ($row['english'] !== '') $details .= wordParagraph($row['english'], '<w:i/>');
            if ($row['author'] !== null) $details .= wordParagraph('Dicatat oleh ' . $row['author'], '<w:color w:val="465D77"/>');
            $pictures = '';
            $imageQuery->execute([$row['id']]);
            while ($image = $imageQuery->fetch(PDO::FETCH_ASSOC)) {
                $size = @getimagesizefromstring($image['data']);
                if (!$size) continue;
                $imageId++;
                $media = 'media/image' . $imageId . '.' . IMAGE_TYPES[$image['mime']];
                $archive->addFromString('word/' . $media, $image['data']);
                $relations .= '<Relationship Id="rId' . $imageId .
                    '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="' . $media . '"/>';
                $pictures .= wordImage($imageId, $image['name'], $size[0], $size[1]);
            }
            $word .= '<w:tr>' . wordCell($widths[0], $fill, wordParagraph($date), $merge) .
                wordCell($widths[1], $fill, wordParagraph(CATEGORIES[$row['category']])) .
                wordCell($widths[2], $fill, $details) . wordCell($widths[3], $fill, $pictures ?: wordParagraph('')) . '</w:tr>';
            $previous = $row['date'];
        }
        $word .= '</w:tbl><w:p/>';
        $archive->addFromString('word/document.xml', <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
<w:body>$word<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>
<w:pgMar w:top="650" w:right="519" w:bottom="650" w:left="519" w:header="300" w:footer="300" w:gutter="0"/>
</w:sectPr></w:body></w:document>
XML);
        $archive->addFromString('[Content_Types].xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Default Extension="jpg" ContentType="image/jpeg"/>
<Default Extension="png" ContentType="image/png"/>
<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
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
        unset($archive);
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="logbook-' . $month . '-' . $scope . '.docx"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store');
        readfile($path);
    } catch (Throwable $exception) {
        error_log((string)$exception);
        http_response_code(500);
        echo 'Laporan gagal dibuat. Coba lagi.';
    } finally {
        if (is_file($path)) unlink($path);
        unlink($base);
    }
    exit;
}
