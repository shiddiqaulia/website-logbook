<?php
const ASSET_PAGES = [
    'laptops'=>['Data Laptop','laptop'], 'enterprise'=>['Data Aset Enterprise IT','boxes'],
    'history'=>['Riwayat Aset','clock-history'], 'eit'=>['EIT Pakai','person-workspace'],
    'damaged'=>['Rusak','tools']
];

function assetFields(string $page): array {
    if ($page === 'enterprise') return [
        'code'=>'Kode Aset','name'=>'Nama Aset','category'=>'Kategori','brand'=>'Merek','model'=>'Model/Tipe',
        'serial'=>'Nomor Seri','spec'=>'Spesifikasi','acquired'=>'Tanggal Perolehan','source'=>'Sumber Perolehan',
        'value'=>'Nilai Perolehan (Rp)','location'=>'Lokasi Penempatan','staff'=>'Unit/Pengguna','pic'=>'Penanggung Jawab',
        'condition'=>'Kondisi','state'=>'Status Aset','ip'=>'IP Address/Hostname','mac'=>'MAC Address',
        'warranty'=>'Garansi s.d.','checked'=>'Tanggal Pemeriksaan Terakhir','notes'=>'Keterangan'
    ];
    return ['checked'=>'Tanggal Pemeriksaan','name'=>'Nama / No. Inventaris','model'=>'Merek/Model Laptop',
        'code'=>'Kode Inventaris','serial'=>'Serial Number Laptop','chargerId'=>'Serial Number Charger',
        'condition'=>'Kondisi Fisik','charger'=>'Charger'] + ($page === 'laptops'
        ? ['bag'=>'Tas/Kotak','state'=>'Status Kesiapan','staff'=>'Pengguna Saat Ini (Staf)','position'=>'Jabatan Pengguna','location'=>'Lokasi','notes'=>'Keterangan']
        : ['state'=>'Status Kesiapan','issue'=>'Kendala/Temuan','follow'=>'Tindak Lanjut']);
}

function prepareAssets(PDO $db): void {
    // Check both tables before importing any records with the application account.
    $db->query('SELECT 1 FROM inventory_log LIMIT 0');
    $hasAssets = $db->query('SELECT 1 FROM inventory LIMIT 1')->fetchColumn();
    $source = __DIR__.'/storage/assets-source.php';
    if ($hasAssets || !is_file($source)) return;
    $db->beginTransaction();
    try {
        $insert = $db->prepare('INSERT INTO inventory(page,code,details) VALUES(?,?,?)');
        foreach (require $source as $page=>$rows) {
            $keys = array_keys(assetFields($page));
            foreach ($rows as $row) {
                $data = array_combine($keys,array_map('strval',array_pad($row,count($keys),'')));
                if (trim($data['name'])==='') $data['name'] = $data['model'] ?: $data['code'];
                $insert->execute([$page,trim($data['code'] ?? '') ?: null,json_encode($data,JSON_THROW_ON_ERROR)]);
            }
        }
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollBack();
        if ($ex->getCode() !== '23000' || !$db->query('SELECT 1 FROM inventory LIMIT 1')->fetchColumn()) throw $ex;
    }
}

function availableLaptop(array $item): bool {
    $data = $item['data'];
    return $item['page']==='laptops' && $item['borrower']==='' && trim($data['staff'] ?? '')===''
        && ($data['service_status'] ?? '') !== 'Diajukan'
        && ($data['state'] ?? '')==='Siap Digunakan' && ($data['condition'] ?? '')==='Baik';
}

function assetStatus(array $item): string {
    $data = $item['data'] ?? [];
    $page = $item['page'] ?? '';
    if (trim((string)($item['borrower'] ?? '')) !== '') return 'Dipinjam';
    if ($page==='laptops' && ($data['service_status'] ?? '')==='Diajukan') return 'Diservis';
    if (availableLaptop($item)) return 'Tersedia';
    if ($page==='damaged') return 'Rusak';
    if ($page==='eit' || ($page==='laptops' && trim((string)($data['staff'] ?? '')) !== '')) return 'Digunakan';

    $state = trim((string)($data['state'] ?? ''));
    return $state !== '' ? $state : 'Perlu dicek';
}

function assetInput(string $key, bool $required=false, int $limit=150): string {
    $value = trim(postString($key));
    if (($required && $value==='') || mb_strlen($value)>$limit) throw new InvalidArgumentException('Periksa isian wajib dan panjang teks.');
    return $value;
}

function saveAsset(PDO $db,string $page,string $action,string $admin): void {
    if ($page==='history' || !in_array($action,['save','lend','return','swap','service'],true)) throw new InvalidArgumentException('Tindakan tidak valid.');
    $id = (int)postString('id');
    $target = $action==='swap' ? (int)postString('target') : 0;
    $notes = assetInput('memo',false,1000);
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT * FROM inventory WHERE id IN (?,?) ORDER BY id FOR UPDATE');
        $lock->execute([$id,$target]);
        $items = [];
        foreach ($lock as $row) {
            $row['data'] = json_decode($row['details'],true);
            $items[$row['id']] = $row;
        }
        $old = $items[$id] ?? null;
        if (($id || $action!=='save') && (!$old || $old['page']!==$page || $old['version']!=(int)postString('version')))
            throw new InvalidArgumentException('Data telah berubah. Muat ulang halaman.');
        $log = $db->prepare('INSERT INTO inventory_log(recorded,asset_id,code,name,event,previous_location,location,pic,result,notes) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $record = function($id,$data,$event,$result,$before) use ($admin,&$notes,$log) {
            $log->execute([date('Y-m-d H:i:s'),$id,$data['code'],$data['name'],$event,$before,$data['location']??'',$admin,$result,$notes]);
        };
        if ($action==='save') {
            $data = [];
            // Older laptop records can lack an inventory code.
            $requireCode = $page !== 'enterprise' && (!$old || !empty($old['code']) || ($old['data']['code'] ?? '') !== '');
            foreach (assetFields($page) as $key=>$label) {
                $data[$key] = assetInput($key,$key==='name'||($key==='code' && $requireCode),in_array($key,['notes','spec','issue','follow'],true)?2000:150);
            }
            $owner = $page==='enterprise' ? assetInput('owner') : ($old['owner'] ?? '');
            $staff = $data['staff'] ?? '';
            if (($old['borrower']??'')!=='' && $staff!=='' && $staff!==trim($old['data']['staff']??'')) {
                throw new InvalidArgumentException('Kembalikan laptop sebelum menetapkan pengguna.');
            }
            $args = [$page,$data['code']===''?null:$data['code'],json_encode($data,JSON_THROW_ON_ERROR),$owner];
            if ($id) {
                $db->prepare('UPDATE inventory SET page=?,code=?,details=?,owner=?,version=version+1 WHERE id=?')->execute([...$args,$id]);
            } else {
                $db->prepare('INSERT INTO inventory(page,code,details,owner) VALUES(?,?,?,?)')->execute($args);
                $id = $db->lastInsertId();
            }
            $record($id,$data,$old?'Perubahan':'Pendaftaran',implode(' · ',array_filter([$data['state'],$owner,$data['staff']??''])),$old['data']['location']??'');
        } elseif ($action==='service') {
            if ($page!=='laptops' || !$old) throw new InvalidArgumentException('Aksi servis hanya tersedia untuk laptop.');
            $data = $old['data'];
            $serviceStatus = assetInput('service_status',true,40);
            if (!in_array($serviceStatus,['Diajukan','Selesai'],true)) throw new InvalidArgumentException('Status servis tidak valid.');
            $serviceIssue = assetInput('service_issue',true,1000);
            $serviceDate = assetInput('service_date',true,20);
            $serviceVendor = assetInput('service_vendor',false,150);
            $data['service_status'] = $serviceStatus;
            $data['service_issue'] = $serviceIssue;
            $data['service_date'] = $serviceDate;
            $data['service_vendor'] = $serviceVendor;
            $serviceStaff = assetInput('service_staff',true,150);
            $evidence = assetInput('evidence',false,500);
            $data['service_staff'] = $serviceStaff;
            $data['service_evidence'] = $evidence;
            if ($serviceStatus==='Diajukan') $data['state'] = 'Perlu Perbaikan';
            if ($evidence!=='') $notes .= ($notes!==''?' · ':'').'Eviden: '.$evidence;
            $db->prepare('UPDATE inventory SET details=?,version=version+1 WHERE id=?')->execute([json_encode($data,JSON_THROW_ON_ERROR),$id]);
            $record($id,$data,'Servis laptop',$serviceStatus.' · '.$serviceIssue.' · Staff/PIC: '.$serviceStaff,$data['location']??'');
        } else {
            $data = $old['data'];
            $assign = $db->prepare('UPDATE inventory SET borrower=?,version=version+1 WHERE id=?');
            $person = $old['borrower'];
            if ($action==='lend') {
                if (!availableLaptop($old)) throw new InvalidArgumentException('Laptop tidak tersedia.');
                $person = assetInput('borrower',true);
                $loanStaff = assetInput('loan_staff',true,150);
                $evidence = assetInput('evidence',false,500);
                $charger = postString('loan_charger') === '1';
                $bag = postString('loan_bag') === '1';
                $data['loan_charger'] = $charger ? 'Ya' : 'Tidak';
                $data['loan_bag'] = $bag ? 'Ya' : 'Tidak';
                $data['loan_staff'] = $loanStaff;
                $data['loan_evidence'] = $evidence;
                if ($evidence!=='') $notes .= ($notes!==''?' · ':'').'Eviden: '.$evidence;
                $event = 'Peminjaman';
            } else {
                $assigned = $person==='' && trim($data['staff']??'')!=='';
                if ($page!=='laptops' || ($person==='' && !$assigned)) throw new InvalidArgumentException('Tidak ada pengguna aktif.');
                if ($assigned) $person = $data['staff'];
                $event = 'Pengembalian';
                $updateStaff = $db->prepare('UPDATE inventory SET details=?,version=version+1 WHERE id=?');
                if ($action==='swap') {
                    if (!isset($items[$target]) || !availableLaptop($items[$target])) throw new InvalidArgumentException('Laptop pengganti tidak tersedia.');
                    $next = $items[$target]['data'];
                    if ($assigned) {
                        $next['staff'] = $person;
                        $next['position'] = $data['position'];
                        $updateStaff->execute([json_encode($next,JSON_THROW_ON_ERROR),$target]);
                    } else {
                        $assign->execute([$person,$target]);
                    }
                    $record($target,$next,'Tukar masuk',$person.' · dari '.$data['code'],$next['location']??'');
                    $event = 'Tukar keluar';
                    $person .= ' · ke '.$next['code'];
                }
                if ($assigned) {
                    $data['staff'] = $data['position'] = '';
                    $updateStaff->execute([json_encode($data,JSON_THROW_ON_ERROR),$id]);
                }
            }
            if ($action==='lend') {
                $db->prepare('UPDATE inventory SET borrower=?,details=?,version=version+1 WHERE id=?')->execute([$person,json_encode($data,JSON_THROW_ON_ERROR),$id]);
            } elseif ($action==='return') {
                unset($data['loan_staff'],$data['loan_evidence'],$data['loan_charger'],$data['loan_bag']);
                $db->prepare('UPDATE inventory SET borrower=?,details=?,version=version+1 WHERE id=?')->execute(['',json_encode($data,JSON_THROW_ON_ERROR),$id]);
            } elseif (empty($assigned)) {
                $assign->execute(['',$id]);
            }
            if ($action==='lend') {
                $equipment = ['Laptop'];
                if ($charger) $equipment[] = 'Charger';
                if ($bag) $equipment[] = 'Tas';
                $person .= ' · Perlengkapan: '.implode(', ',$equipment).' · Staff/PIC: '.$loanStaff;
            }
            $record($id,$data,$event,$person,$data['location']??'');
        }
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
}
