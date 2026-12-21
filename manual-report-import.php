<?php
declare(strict_types=1);

function activitiesFromReportPdf(string $path): array {
    $config = __DIR__.'/storage/excel-config.php';
    $python = getenv('LOGBOOK_PYTHON') ?: (is_file($config) ? require $config : 'python');
    $process = @proc_open([$python,'-I',__DIR__.'/storage/summary_pdf.py',$path],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','a']],$pipes);
    if (!is_resource($process)) throw new InvalidArgumentException('Pembaca PDF belum tersedia.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $code = proc_close($process);
    $data = json_decode($output,true);
    if ($code!==0 || !is_array($data)) throw new InvalidArgumentException('PDF tidak dapat diproses. Periksa instalasi Python dan pypdf.');
    if (!empty($data['error'])) throw new InvalidArgumentException($data['error']);
    return $data['activities'];
}

function importPdfActivities(PDO $db, array $user, array $activities, string $category): array {
    if (!isset(CATEGORIES[$category])) throw new InvalidArgumentException('Pilih jenis laporan untuk kegiatan impor.');
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$user['id']]);
        $check = $db->prepare('SELECT id FROM activities WHERE owner_id=? AND category=? AND date=? AND details=? LIMIT 1');
        $insert = $db->prepare('INSERT INTO activities(category,date,title,details,english,owner_id,unit) VALUES (?,?,?,?,?,?,?)');
        $added = $skipped = 0;
        foreach ($activities as $row) {
            $check->execute([$user['id'],$category,$row['date'],$row['details']]);
            if ($check->fetchColumn()) { $skipped++; continue; }
            $insert->execute([$category,$row['date'],$row['title'],$row['details'],$row['english'],$user['id'],$user['unit']??'enterprise-it']);
            $added++;
        }
        $db->commit();
        return [$added,$skipped];
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
}

function summaryFromReportDocx(string $path): array {
    $report = readManualReportDocx($path);
    $sections = [];
    $labels = ['introduction'=>['Pendahuluan','Introduction'], 'objectives'=>['Tujuan','Objectives'], 'scope'=>['Ruang Lingkup','Scope'], 'closing'=>['Penutup','Closing']];
    foreach ($labels as $key=>[$title,$titleEn]) {
        $source = $report[$key] ?? '';
        if ($source==='') continue;
        $english = $report[$key.'_en'] ?? '';
        $parts = [];
        $count = max((int)ceil(mb_strlen($source)/1000),(int)ceil(mb_strlen($english)/2000));
        $sourceSize = max(1,(int)ceil(mb_strlen($source)/$count));
        $englishSize = max(1,(int)ceil(mb_strlen($english)/$count));
        while ($source!=='' || $english!=='') {
            $parts[] = [mb_substr($source,0,$sourceSize),mb_substr($english,0,$englishSize)];
            $source = mb_substr($source,$sourceSize);
            $english = mb_substr($english,$englishSize);
        }
        foreach ($parts as $i=>[$id,$en]) {
            if ($id==='') {
                $sections[count($sections)-1]['en'] .= $en;
                continue;
            }
            $suffix = count($parts)>1 ? ' ('.($i+1).')' : '';
            $sections[] = ['title'=>$title.$suffix,'titleEn'=>$titleEn.$suffix,'id'=>$id,'en'=>$en];
        }
    }
    if (!$sections || count($sections)>30) throw new InvalidArgumentException('Isi laporan tidak sesuai atau melebihi 30 bagian ringkasan.');
    return $sections;
}

function readManualReportDocx(string $path): array {
    try {
        $zip = new PharData($path);
        if (!isset($zip['word/document.xml']) || $zip['word/document.xml']->getSize()>12*1024*1024) throw new InvalidArgumentException('Isi dokumen terlalu besar atau format tidak sesuai.');
        $xml = $zip['word/document.xml']->getContent();
    } catch (UnexpectedValueException | BadMethodCallException $ex) {
        throw new InvalidArgumentException('File Word tidak dapat dibaca.');
    }
    if (!$xml || stripos($xml,'<!DOCTYPE')!==false) throw new InvalidArgumentException('Format dokumen tidak didukung.');
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xml, LIBXML_NONET)) throw new InvalidArgumentException('Isi Word tidak valid.');
    $xp = new DOMXPath($dom);
    $xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $text = function(DOMNode $node) use ($xp): string {
        $lines = [];
        foreach ($xp->query('self::w:p | .//w:p',$node) as $p) {
            $line = '';
            foreach ($xp->query('.//w:t | .//w:br | .//w:tab',$p) as $t) $line .= $t->localName==='t' ? $t->textContent : "\n";
            if (trim($line)!=='') $lines[] = trim($line);
        }
        return implode("\n",$lines);
    };
    $data = [];
    $headings = ['pendahuluan'=>'introduction','introduction'=>'introduction_en','tujuan'=>'objectives','objectives'=>'objectives_en','ruang lingkup'=>'scope','scope'=>'scope_en','penutup'=>'closing','closing'=>'closing_en'];
    foreach ($xp->query('//w:tbl/w:tr/w:tc') as $cell) {
        $content = $text($cell);
        if (preg_match_all('/^\h*(?:\d+[.)]?\h*)?(Pendahuluan|Introduction|Tujuan|Objectives|Ruang\h+Lingkup|Scope|Penutup|Closing)\h*$/miu',$content,$matches,PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i=>$match) {
                $start = $match[1]+strlen($match[0]);
                $end = $matches[0][$i+1][1]??strlen($content);
                $heading = strtolower(preg_replace('/\h+/u',' ',$matches[1][$i][0]));
                $data[$headings[$heading]] = trim(substr($content,$start,$end-$start));
            }
        }
        foreach (['Diperiksa oleh'=>'reviewed','Dibuat oleh'=>'prepared','Mengetahui'=>'acknowledged'] as $label=>$key) {
            if (!str_starts_with($content,$label)) continue;
            $lines = explode("\n",$content);
            if (count($lines)>=4) {
                $data[$key] = trim(array_pop($lines));
                $data[$key.'_role'] = trim(implode("\n",array_slice($lines,2)));
            }
        }
    }
    foreach ($xp->query('/w:document/w:body/w:p') as $p) {
        $line = $text($p);
        if (preg_match('/^PT\s+/i',$line)) $data['company']=$line;
        if (preg_match('/^UNIT\s+(.+)$/i',$line,$m)) $data['unit']=$m[1];
    }
    foreach ($xp->query('//w:tbl/w:tr') as $row) {
        $cells = $xp->query('./w:tc',$row);
        if ($cells->length!==2) continue;
        $name = $text($cells->item(0));
        $role = $text($cells->item(1));
        if (preg_match('/^\d+[.)]\s*(.+)$/u',$name,$m) && str_starts_with($role,':')) {
            $data['members'][]=['name'=>$m[1],'role'=>trim(ltrim($role,':'))];
        }
    }
    if (empty($data['introduction']) && empty($data['closing'])) throw new InvalidArgumentException('Bagian laporan tidak dikenali. Gunakan format laporan bulanan bilingual yang sesuai.');
    return $data;
}
