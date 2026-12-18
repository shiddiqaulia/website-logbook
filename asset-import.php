<?php
declare(strict_types=1);

function assetExcelProcess(array $payload, ?string $file=null): string {
    $page = (string)($payload['page'] ?? '');
    if (!isset(ASSET_PAGES[$page]) || $page==='history') {
        throw new InvalidArgumentException('Pilih halaman pendataan aset.');
    }
    $config = __DIR__.'/storage/excel-config.php';
    $python = getenv('LOGBOOK_PYTHON') ?: (is_file($config) ? require $config : 'python');
    $command = [$python, '-I', __DIR__.'/storage/asset_excel.py'];
    if ($file !== null) $command[] = $file;
    $process = @proc_open($command, [
        0=>['pipe','r'], 1=>['pipe','w'], 2=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','a']
    ], $pipes, __DIR__.'/storage', null, ['bypass_shell'=>true]);
    $error = 'Excel tidak dapat diproses. Periksa format file dan instalasi Python dengan openpyxl.';
    if (!is_resource($process)) throw new InvalidArgumentException($error);
    $fields = assetFields($page);
    if ($page==='enterprise') $fields['owner'] = 'Nama pemilik aset';
    fwrite($pipes[0],json_encode($payload + ['page'=>$page,'title'=>ASSET_PAGES[$page][0],
        'fields'=>$fields,'pages'=>array_column(ASSET_PAGES,0)],JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process)!==0 || !$output) throw new InvalidArgumentException($error);
    return $output;
}

function assetExcel(string $page, ?string $file=null): string {
    return assetExcelProcess(['page'=>$page,'operation'=>'template'], $file);
}

function assetExcelExport(string $page, array $rows, array $columns): string {
    if (!$columns) {
        throw new InvalidArgumentException('Kolom ekspor aset belum tersedia. Muat ulang halaman dan coba kembali.');
    }
    return assetExcelProcess(['page'=>$page,'operation'=>'export','rows'=>$rows,'columns'=>$columns]);
}

function importAssetFile(PDO $db,string $page,string $admin,array $upload): string {
    if (($upload['error']??-1)!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])
        || strtolower(pathinfo($upload['name'],PATHINFO_EXTENSION))!=='xlsx' || $upload['size']>5*1024*1024) {
        throw new InvalidArgumentException('Pilih file Excel .xlsx maksimal 5 MB.');
    }
    $parsed = json_decode(assetExcel($page,$upload['tmp_name']),true,32,JSON_THROW_ON_ERROR);
    if (empty($parsed['rows'])) throw new InvalidArgumentException($parsed['error']??'File Excel kosong.');
    return insertAssetRows($db,$page,$admin,$parsed['rows']);
}

function insertAssetRows(PDO $db,string $page,string $admin,array $rows): string {
    $fields = assetFields($page);
    $added = $skipped = 0;
    $db->beginTransaction();
    try {
        $insert = $db->prepare('INSERT INTO inventory(page,code,details,owner) VALUES (?,?,?,?)');
        $log = $db->prepare('INSERT INTO inventory_log(recorded,asset_id,code,name,event,previous_location,location,pic,result,notes)
            VALUES(?,?,?,?,?,?,?,?,?,?)');
        $serials = [];
        if ($page==='enterprise') {
            $existing = $db->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(details,'$.serial')) FROM inventory WHERE page='enterprise' FOR UPDATE");
            foreach ($existing->fetchAll(PDO::FETCH_COLUMN) as $serial) {
                if ($serial !== null) $serials[mb_strtolower(trim($serial))] = true;
            }
        }
        foreach ($rows as [$number,$values]) {
            $data = array_replace(array_fill_keys(array_keys($fields),''),array_intersect_key($values,$fields));
            $owner = $values['owner']??'';
            $serial = mb_strtolower($data['serial']);
            if ($data['code']==='' && ($page!=='enterprise' || $serial==='')) {
                $required = $page==='enterprise'?'Kode aset atau nomor seri':'Kode inventaris';
                throw new InvalidArgumentException("Baris $number: $required wajib diisi. Impor dibatalkan.");
            }
            if ($data['name']==='') $data['name'] = $data['model'];
            if ($data['name']==='') throw new InvalidArgumentException("Baris $number: nama atau model wajib diisi. Impor dibatalkan.");
            foreach ($data + ['owner'=>$owner] as $key=>$value) {
                $limit = in_array($key,['notes','spec','issue','follow'],true)?2000:150;
                if (mb_strlen($value)>$limit) {
                    $label = $fields[$key]??'Nama pemilik';
                    throw new InvalidArgumentException("Baris $number: $label melebihi $limit karakter. Impor dibatalkan.");
                }
            }
            if ($serial!=='' && isset($serials[$serial])) {
                $skipped++;
                continue;
            }
            try {
                $insert->execute([$page,$data['code']===''?null:$data['code'],json_encode($data,JSON_THROW_ON_ERROR),$owner]);
            } catch (PDOException $ex) {
                if (($ex->errorInfo[1]??0)!==1062) throw $ex;
                $skipped++;
                continue;
            }
            $log->execute([date('Y-m-d H:i:s'),$db->lastInsertId(),$data['code'],$data['name'],'Impor Excel','',
                $data['location']??'',$admin,ASSET_PAGES[$page][0],"Baris $number"]);
            if ($page==='enterprise' && $serial!=='') $serials[$serial]=true;
            $added++;
        }
        $db->commit();
        return "Impor selesai. $added aset ditambahkan, $skipped duplikat dilewati.";
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
}
