<?php
declare(strict_types=1);

// The supplied Word document is retained as the source of page layout, styles,
// cover, headers, footers and signatures. Only report content is replaced.
function templateText(DOMDocument $doc, DOMNode $prototype, string $text): DOMNode {
    $copy = $prototype->cloneNode(true);
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $runs = $xpath->query('.//w:r', $copy);
    $style = $runs->length ? $xpath->query('./w:rPr', $runs->item(0))->item(0)?->cloneNode(true) : null;
    foreach (iterator_to_array($copy->childNodes) as $child) {
        if ($child->localName !== 'pPr') $copy->removeChild($child);
    }
    $w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $run = $doc->createElementNS($w, 'w:r');
    if ($style) $run->appendChild($style);
    foreach (preg_split('/\R/u', $text) ?: [''] as $i => $line) {
        if ($i) $run->appendChild($doc->createElementNS($w, 'w:br'));
        $node = $doc->createElementNS($w, 'w:t');
        $node->setAttribute('xml:space', 'preserve');
        $node->appendChild($doc->createTextNode($line));
        $run->appendChild($node);
    }
    $copy->appendChild($run);
    return $copy;
}

function templateCell(DOMDocument $doc, DOMXPath $xp, DOMNode $cell, string $text, ?DOMNode $prototype = null): void {
    $prototype ??= $xp->query('./w:p', $cell)->item(0);
    if (!$prototype) throw new RuntimeException('Struktur sel template tidak dikenal.');
    $paragraph = templateText($doc, $prototype, $text);
    foreach (iterator_to_array($cell->childNodes) as $child) {
        if ($child->localName !== 'tcPr') $cell->removeChild($child);
    }
    $cell->appendChild($paragraph);
}

function downloadMonthlyTemplate(PDO $db, array $entries, string $month, string $monthName, array $manual): never {
    require_once __DIR__.'/word.php';
    $source = __DIR__.'/storage/monthly-report-template.docx';
    try {
        $package = new PharData($source);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadXML($package['word/document.xml']->getContent(), LIBXML_NONET);
        $xp = new DOMXPath($document);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $body = $xp->query('//w:body')->item(0);
        $top = [];
        foreach ($body->childNodes as $node) if ($node->nodeType === XML_ELEMENT_NODE) $top[] = $node;
        $paragraphs = [];
        $tables = [];
        foreach ($top as $node) {
            if ($node->localName === 'p') $paragraphs[] = $node;
            if ($node->localName === 'tbl') $tables[] = $node;
        }
        if (count($tables) < 6) throw new RuntimeException('Struktur dokumen template tidak sesuai.');
        $topText = [strtoupper($manual['company']), 'LAPORAN BULANAN', 'UNIT '.strtoupper($manual['unit']), 'PERIODE '.strtoupper($monthName)];
        for ($i=0; $i<4; $i++) $body->replaceChild(templateText($document, $paragraphs[$i], $topText[$i]), $paragraphs[$i]);
        // Team table: clone the source row pattern, keeping its two-column design.
        $teamRows = $xp->query('./w:tr', $tables[0]);
        $teamPrototype = $teamRows->item(0)->cloneNode(true);
        foreach (iterator_to_array($teamRows) as $row) $tables[0]->removeChild($row);
        require_once __DIR__.'/manual-report.php';
        foreach (manualTeam($manual) as $i => $member) {
            $row = $teamPrototype->cloneNode(true);
            $cells = $xp->query('./w:tc', $row);
            templateCell($document, $xp, $cells->item(0), ($i+1).'. '.$member['name']);
            templateCell($document, $xp, $cells->item(1), $member['role']);
            $tables[0]->appendChild($row);
        }
        $labels = ['introduction'=>['Pendahuluan','Introduction'], 'objectives'=>['Tujuan','Objectives'], 'scope'=>['Ruang Lingkup','Scope of Work']];
        $introCells = $xp->query('./w:tr/w:tc', $tables[1]);
        foreach ([0=>'id',1=>'en'] as $position => $lang) {
            $cell = $introCells->item($position);
            $head = $xp->query('./w:p', $cell)->item(0);
            $bodyStyle = $xp->query('./w:p', $cell)->item(1) ?: $head;
            foreach (iterator_to_array($cell->childNodes) as $child) if ($child->localName !== 'tcPr') $cell->removeChild($child);
            foreach ($labels as $field => [$idLabel,$enLabel]) {
                $cell->appendChild(templateText($document, $head, $position ? $enLabel : $idLabel));
                $cell->appendChild(templateText($document, $bodyStyle, $manual[$field.($position ? '_en' : '')]));
            }
        }
        // One source activity becomes one Word table row. Keep the source table header.
        $activityRows = $xp->query('./w:tr', $tables[2]);
        $activityPrototype = $activityRows->item(1)->cloneNode(true);
        foreach (iterator_to_array($activityRows) as $i=>$row) if ($i > 0) $tables[2]->removeChild($row);
        $extraMedia = [];
        $evidenceQuery = $db->prepare('SELECT name,mime,data FROM evidence WHERE activity_id=? ORDER BY id');
        $rels = new DOMDocument('1.0', 'UTF-8');
        $rels->loadXML($package['word/_rels/document.xml.rels']->getContent(), LIBXML_NONET);
        $relsRoot = $rels->documentElement;
        $relNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $nextId = 90000;
        foreach ($entries as $i=>$entry) {
            $row = $activityPrototype->cloneNode(true);
            $cells = $xp->query('./w:tc', $row);
            $date = (new DateTimeImmutable($entry['date']))->format('l, d F Y');
            $category = CATEGORIES[$entry['category']] ?? $entry['category'];
            $details = $category."\n".trim($entry['details']).($entry['english'] !== '' ? "\n".trim($entry['english']) : '');
            $values = [(string)($i+1), $date, $details, trim($entry['title'])];
            for ($c=0; $c<4; $c++) templateCell($document, $xp, $cells->item($c), $values[$c]);
            $evidenceQuery->execute([(int)$entry['id']]);
            foreach ($evidenceQuery->fetchAll(PDO::FETCH_ASSOC) as $photo) {
                if (!isset(IMAGE_TYPES[$photo['mime']])) continue;
                $dimensions = @getimagesizefromstring($photo['data']);
                if (!$dimensions) continue;
                $imageId = $nextId++;
                $mediaName = 'report-evidence-'.$imageId.'.'.IMAGE_TYPES[$photo['mime']];
                $extraMedia['word/media/'.$mediaName] = $photo['data'];
                $relation = $rels->createElementNS($relNs, 'Relationship');
                $relation->setAttribute('Id', 'rId'.$imageId);
                $relation->setAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image');
                $relation->setAttribute('Target', 'media/'.$mediaName);
                $relsRoot->appendChild($relation);
                $drawing = new DOMDocument('1.0', 'UTF-8');
                $wrapped = '<root xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                    .wordImage($imageId, $photo['name'], $dimensions[0], $dimensions[1]).'</root>';
                if ($drawing->loadXML($wrapped, LIBXML_NONET)) {
                    $paragraph = $document->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:p');
                    $paragraph->appendChild($document->importNode($drawing->documentElement->firstChild, true));
                    $cells->item(3)->appendChild($paragraph);
                }
            }
            $tables[2]->appendChild($row);
        }
        $closingCells = $xp->query('./w:tr/w:tc', $tables[3]);
        foreach (['closing'=>'7. PENUTUP', 'closing_en'=>'7. CLOSING'] as $field=>$heading) {
            $cell = $closingCells->item($field === 'closing' ? 0 : 1);
            $paragraph = templateText($document, $xp->query('./w:p[2]', $cell)->item(0), $manual[$field]);
            $props = $xp->query('./w:r/w:rPr', $paragraph)->item(0);
            $w = $cell->namespaceURI;
            if (!$props) {
                $run = $xp->query('./w:r', $paragraph)->item(0);
                $props = $run->insertBefore($document->createElementNS($w, 'w:rPr'), $run->firstChild);
            }
            foreach (['b','bCs'] as $tag) {
                $bold = $xp->query('./w:'.$tag, $props)->item(0) ?? $props->appendChild($document->createElementNS($w, 'w:'.$tag));
                $bold->setAttributeNS($w, 'w:val', '0');
            }
            templateCell($document, $xp, $cell, $heading);
            $cell->appendChild($paragraph);
        }
        // Keep the three approval rows together without forcing a page break.
        $approval = $tables[4];
        $signature = $xp->query('./w:tr/w:tc', $approval);
        $date = $signature->item(0);
        $lastRow = $xp->query('./w:tr', $tables[5])->item(0);
        $last = $xp->query('./w:tc', $lastRow)->item(0);
        $last->replaceChild($xp->query('./w:tcPr', $date)->item(0)->cloneNode(true), $xp->query('./w:tcPr', $last)->item(0));
        $approval->appendChild($lastRow);
        $body->removeChild($tables[5]);
        foreach ($xp->query('./w:tr', $approval) as $row) {
            $rowProperties = $xp->query('./w:trPr', $row)->item(0)
                ?? $row->insertBefore($document->createElementNS($w, 'w:trPr'), $row->firstChild);
            $rowProperties->appendChild($document->createElementNS($w, 'w:cantSplit'));
        }
        $addApprovalLine = static function (DOMNode $cell, DOMNode $prototype, string $text, string $align,
            int $space, bool $keepNext, bool $bold = false, bool $italic = false) use ($document, $xp, $w): void {
            $paragraph = templateText($document, $prototype, $text);
            $props = $xp->query('./w:pPr', $paragraph)->item(0);
            if ($props) $paragraph->removeChild($props);
            $format = $document->createDocumentFragment();
            $format->appendXML('<w:pPr xmlns:w="'.$w.'"><w:keepNext w:val="'.(int)$keepNext.'"/>'
                .'<w:keepLines/><w:pageBreakBefore w:val="0"/><w:spacing w:before="'.$space.'" w:after="0"/>'
                .'<w:jc w:val="'.$align.'"/></w:pPr>');
            $paragraph->insertBefore($format, $paragraph->firstChild);
            $run = $xp->query('./w:r', $paragraph)->item(0);
            $runProps = $xp->query('./w:rPr', $run)->item(0);
            if (!$runProps) $runProps = $run->insertBefore($document->createElementNS($w, 'w:rPr'), $run->firstChild);
            foreach (['b'=>$bold, 'bCs'=>$bold, 'i'=>$italic, 'iCs'=>$italic] as $tag=>$enabled) {
                $property = $xp->query('./w:'.$tag, $runProps)->item(0);
                if (!$property) $property = $runProps->appendChild($document->createElementNS($w, 'w:'.$tag));
                $property->setAttributeNS($w, 'w:val', (string)(int)$enabled);
            }
            $cell->appendChild($paragraph);
        };
        $months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        $datePrototype = $xp->query('./w:p', $date)->item(0);
        foreach (iterator_to_array($date->childNodes) as $child) {
            if ($child->localName !== 'tcPr') $date->removeChild($child);
        }
        $addApprovalLine($date, $datePrototype, 'Deli Serdang, '.date('d').' '.$months[(int)date('n')-1].' '.date('Y'), 'right', 240, true);
        foreach ([
            [$signature->item(1), 'reviewed', 'Diperiksa oleh', 'Reviewed by,'],
            [$signature->item(2), 'prepared', 'Dibuat oleh,', 'Prepared by,'],
            [$last, 'acknowledged', 'Mengetahui,', 'Acknowledged by,'],
        ] as [$cell, $key, $label, $englishLabel]) {
            $prototype = $xp->query('./w:p', $cell)->item(0)->cloneNode(true);
            foreach (iterator_to_array($cell->childNodes) as $child) if ($child->localName !== 'tcPr') $cell->removeChild($child);
            $addApprovalLine($cell, $prototype, $label, 'center', 200, true);
            $addApprovalLine($cell, $prototype, $englishLabel, 'center', 0, true, false, true);
            $addApprovalLine($cell, $prototype, $manual[$key.'_role'] ?? '', 'center', 0, true);
            $addApprovalLine($cell, $prototype, mb_strtoupper($manual[$key], 'UTF-8'),
                'center', 880, $key !== 'acknowledged', true);
        }
        $stream = tmpfile();
        if (!$stream) throw new RuntimeException('Tidak dapat membuat dokumen sementara.');
        $output = new ReportPackage($stream);
        foreach (new RecursiveIteratorIterator($package) as $file) {
            $path = substr($file->getPathName(), strlen('phar://'.$source.'/'));
            $content = match ($path) {
                'word/document.xml' => $document->saveXML(),
                'word/_rels/document.xml.rels' => $rels->saveXML(),
                default => $file->getContent(),
            };
            $output->addFromString($path, $content);
        }
        foreach ($extraMedia as $path=>$content) $output->addFromString($path, $content);
        $output->finish();
        $size = ftell($stream);
        rewind($stream);
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="laporan-bulanan-'.$month.'.docx"');
        header('Content-Length: '.$size);
        header('Cache-Control: private, no-store');
        fpassthru($stream);
        fclose($stream);
    } catch (Throwable $exception) {
        error_log('Monthly Word template: '.$exception);
        http_response_code(500);
        echo 'Laporan Word gagal dibuat. Periksa template dan coba lagi.';
    }
    exit;
}
