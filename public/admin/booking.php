<?php
require_once __DIR__.'/_module.php';
$pdo=db();
$q=trim((string)($_GET['q']??''));
$customers=$pdo->query('SELECT pelanggan_id,nama_pelanggan FROM pelanggan ORDER BY nama_pelanggan')->fetchAll();
$branches=$pdo->query('SELECT cabang_id,nama_cabang FROM cabang ORDER BY nama_cabang')->fetchAll();
$kapsters=$pdo->query("SELECT k.staff_id,s.nama_staff,s.cabang_id FROM kapster k JOIN staff s ON s.staff_id=k.staff_id ORDER BY s.nama_staff")->fetchAll();
$services=$pdo->query('SELECT layanan_id,nama_layanan,harga_layanan FROM layanan ORDER BY nama_layanan')->fetchAll();
$products=$pdo->query('SELECT produk_id,nama_produk,stok FROM produk ORDER BY nama_produk')->fetchAll();

bm_post($pdo,function()use($pdo){
    $a=$_POST['action']??'';

    if($a==='create'){
        $customer=$_POST['pelanggan']??'';
        $branch=$_POST['cabang']??'';
        $kapster=$_POST['kapster']??'';
        $service=$_POST['layanan']??'';
        $when=str_replace('T',' ',(string)($_POST['waktu']??''));
        if(!$customer||!$branch||!$kapster||!$service||!$when) throw new RuntimeException('Lengkapi pelanggan, cabang, kapster, layanan, dan waktu booking.');
        $dt=new DateTimeImmutable($when);
        $slot=$dt->format('H:i');
        if($slot<'10:00'||$slot>'20:00') throw new RuntimeException('Jam mulai booking tersedia setiap hari pukul 10.00–20.00 WIB.');
        if($dt->format('Y-m-d H:i') < (new DateTimeImmutable('now'))->format('Y-m-d H:i')) throw new RuntimeException('Waktu booking yang sudah lewat tidak dapat dipilih. Waktu saat ini masih diperbolehkan.');
        $pdo->beginTransaction();
        $customerLock=$pdo->prepare('SELECT pelanggan_id FROM pelanggan WHERE pelanggan_id=:p FOR UPDATE');
        $customerLock->execute(['p'=>$customer]);
        if(!$customerLock->fetchColumn()) throw new RuntimeException('Pelanggan tidak ditemukan.');
        $check=$pdo->prepare('SELECT k.staff_id FROM kapster k JOIN staff s ON s.staff_id=k.staff_id WHERE k.staff_id=:k AND s.cabang_id=:c FOR UPDATE OF k,s');
        $check->execute(['k'=>$kapster,'c'=>$branch]);
        if(!$check->fetchColumn()) throw new RuntimeException('Kapster tidak terdaftar pada cabang yang dipilih.');
        $conf=$pdo->prepare("SELECT COUNT(*) FROM booking WHERE status IN ('Pending','Confirmed') AND (staffkapster_id=:k OR pelanggan_id=:p) AND ABS(EXTRACT(EPOCH FROM (waktu_booking-CAST(:w AS timestamp)))) < 3600");
        $conf->execute(['k'=>$kapster,'p'=>$customer,'w'=>$dt->format('Y-m-d H:i:s')]);
        if((int)$conf->fetchColumn()>0) throw new RuntimeException('Jadwal bentrok: pelanggan atau kapster memiliki booking Pending/Confirmed dalam rentang 1 jam.');
        $id=bm_id($pdo,'booking','booking_id','B',3,13);
        $s=$pdo->prepare("INSERT INTO booking(booking_id,pelanggan_id,cabang_id,staffkapster_id,waktu_booking,status) VALUES(:id,:p,:c,:k,:w,'Pending')");
        $s->execute(['id'=>$id,'p'=>$customer,'c'=>$branch,'k'=>$kapster,'w'=>$dt->format('Y-m-d H:i:s')]);
        $sv=$pdo->prepare('SELECT harga_layanan FROM layanan WHERE layanan_id=:id');
        $sv->execute(['id'=>$service]);
        $price=$sv->fetchColumn();
        if($price===false) throw new RuntimeException('Layanan tidak ditemukan.');
        $detail=bm_id($pdo,'detail_booking','detailbooking_id','DB',2,14);
        $ins=$pdo->prepare('INSERT INTO detail_booking(detailbooking_id,booking_id,layanan_id,subtotal) VALUES(:id,:b,:l,:s)');
        $ins->execute(['id'=>$detail,'b'=>$id,'l'=>$service,'s'=>$price]);
        $pdo->commit();
        bm_flash("Booking {$id} berhasil dibuat dengan status Pending.");
    }

    if($a==='add_service'){
        $booking=$_POST['booking']??'';
        $service=$_POST['service']??'';
        if(!$booking||!$service) throw new RuntimeException('Pilih booking dan layanan.');
        $pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT status FROM booking WHERE booking_id=:id FOR UPDATE');
        $lock->execute(['id'=>$booking]);
        if(!in_array($lock->fetchColumn(),['Pending','Confirmed'],true)) throw new RuntimeException('Layanan tambahan hanya dapat dimasukkan pada booking Pending atau Confirmed.');
        $price=$pdo->prepare('SELECT harga_layanan FROM layanan WHERE layanan_id=:id');
        $price->execute(['id'=>$service]);
        $amount=$price->fetchColumn();
        if($amount===false) throw new RuntimeException('Layanan tidak ditemukan.');
        $detail=bm_id($pdo,'detail_booking','detailbooking_id','DB',2,14);
        $ins=$pdo->prepare('INSERT INTO detail_booking(detailbooking_id,booking_id,layanan_id,subtotal) VALUES(:id,:b,:l,:s)');
        $ins->execute(['id'=>$detail,'b'=>$booking,'l'=>$service,'s'=>$amount]);
        $pdo->commit();
        bm_flash('Layanan tambahan berhasil dimasukkan ke booking.');
    }

    if($a==='status'){
        $id=$_POST['id']??'';
        $to=$_POST['status']??'';
        $pdo->beginTransaction();
        $s=$pdo->prepare('SELECT status FROM booking WHERE booking_id=:id FOR UPDATE');
        $s->execute(['id'=>$id]);
        $from=$s->fetchColumn();
        $allowed=['Pending'=>['Confirmed','Cancelled'],'Confirmed'=>['Done']];
        if(!$from||!in_array($to,$allowed[$from]??[],true)) throw new RuntimeException('Perubahan status tidak diizinkan. Alur: Pending → Confirmed → Done; Pending → Cancelled.');
        $u=$pdo->prepare('UPDATE booking SET status=:s WHERE booking_id=:id');
        $u->execute(['s'=>$to,'id'=>$id]);
        if($to==='Confirmed') bm_sync_booking_schedule($pdo, (string)$id);
        $pdo->commit();
        bm_flash("Status booking {$id} diubah menjadi {$to}.");
    }

    // Hapus Pending, Cancelled, atau Confirmed jika belum memiliki data transaksi terkait.
    if($a==='delete_booking'){
        $id=trim((string)($_POST['id']??''));
        if($id==='') throw new RuntimeException('ID booking tidak valid.');
        $pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT status FROM booking WHERE booking_id=:id FOR UPDATE');
        $lock->execute(['id'=>$id]);
        $status=$lock->fetchColumn();
        if($status===false) throw new RuntimeException('Booking tidak ditemukan.');
        if(!in_array($status,['Pending','Cancelled','Confirmed'],true)) throw new RuntimeException('Booking berstatus Done tidak dapat dihapus.');

        $payment=$pdo->prepare('SELECT EXISTS(SELECT 1 FROM pembayaran WHERE booking_id=:id)');
        $payment->execute(['id'=>$id]);
        if($payment->fetchColumn()) throw new RuntimeException('Booking tidak bisa dihapus karena sudah memiliki pembayaran.');

        $review=$pdo->prepare('SELECT EXISTS(SELECT 1 FROM ulasan WHERE booking_id=:id)');
        $review->execute(['id'=>$id]);
        if($review->fetchColumn()) throw new RuntimeException('Booking tidak bisa dihapus karena sudah memiliki ulasan.');

        $usage=$pdo->prepare('SELECT EXISTS(SELECT 1 FROM produk_digunakan pd JOIN detail_booking db ON db.detailbooking_id=pd.detailbooking_id WHERE db.booking_id=:id)');
        $usage->execute(['id'=>$id]);
        if($usage->fetchColumn()) throw new RuntimeException('Booking tidak bisa dihapus karena memiliki catatan produk digunakan.');

        // Hapus detail layanan secara eksplisit setelah seluruh dependensi diperiksa.
        $deleteDetails=$pdo->prepare('DELETE FROM detail_booking WHERE booking_id=:id');
        $deleteDetails->execute(['id'=>$id]);
        $delete=$pdo->prepare('DELETE FROM booking WHERE booking_id=:id');
        $delete->execute(['id'=>$id]);
        $pdo->commit();
        bm_flash("Booking {$id} berhasil dihapus.");
    }

    if($a==='update_product'){
        $rowId=$_POST['row_id']??'';
        $newProduct=$_POST['product']??'';
        $newQty=(int)($_POST['qty']??0);
        if(!$rowId||!$newProduct||$newQty<1) throw new RuntimeException('Pilih produk dan jumlah minimal 1.');
        $pdo->beginTransaction();
        $old=$pdo->prepare('SELECT pd.*,db.booking_id FROM produk_digunakan pd JOIN detail_booking db ON db.detailbooking_id=pd.detailbooking_id WHERE pd.produkdigunakan_id=:id FOR UPDATE');
        $old->execute(['id'=>$rowId]);
        $oldRow=$old->fetch();
        if(!$oldRow) throw new RuntimeException('Catatan produk tidak ditemukan.');
        $bs=$pdo->prepare('SELECT status FROM booking WHERE booking_id=:b FOR UPDATE');
        $bs->execute(['b'=>$oldRow['booking_id']]);
        if($bs->fetchColumn()!=='Done') throw new RuntimeException('Produk hanya dapat diedit pada booking Done.');
        $ids=array_values(array_unique([$oldRow['produk_id'],$newProduct]));
        sort($ids);
        $stocks=[];
        foreach($ids as $pid){
            $lk=$pdo->prepare('SELECT stok FROM produk WHERE produk_id=:p FOR UPDATE');
            $lk->execute(['p'=>$pid]);
            $stocks[$pid]=$lk->fetchColumn();
            if($stocks[$pid]===false) throw new RuntimeException('Produk tidak ditemukan.');
        }
        $legacy=preg_match('/^PD0[1-5]$/',$rowId)===1;
        $available=(int)$stocks[$newProduct]+((!$legacy&&$newProduct===$oldRow['produk_id'])?(int)$oldRow['jumlah_produk']:0);
        if($available<$newQty) throw new RuntimeException('Stok tidak mencukupi untuk perubahan ini.');
        if(!$legacy){
            $restore=$pdo->prepare('UPDATE produk SET stok=stok+:q WHERE produk_id=:p');
            $restore->execute(['q'=>$oldRow['jumlah_produk'],'p'=>$oldRow['produk_id']]);
        }
        $take=$pdo->prepare('UPDATE produk SET stok=stok-:q WHERE produk_id=:p');
        $take->execute(['q'=>$newQty,'p'=>$newProduct]);
        $upd=$pdo->prepare('UPDATE produk_digunakan SET produk_id=:p,jumlah_produk=:q WHERE produkdigunakan_id=:id');
        $upd->execute(['p'=>$newProduct,'q'=>$newQty,'id'=>$rowId]);
        $pdo->commit();
        bm_flash('Catatan produk diperbarui dan stok disesuaikan.');
    }

    if($a==='delete_product'){
        $rowId=$_POST['row_id']??'';
        $pdo->beginTransaction();
        $old=$pdo->prepare('SELECT pd.*,db.booking_id FROM produk_digunakan pd JOIN detail_booking db ON db.detailbooking_id=pd.detailbooking_id WHERE pd.produkdigunakan_id=:id FOR UPDATE');
        $old->execute(['id'=>$rowId]);
        $oldRow=$old->fetch();
        if(!$oldRow) throw new RuntimeException('Catatan produk tidak ditemukan.');
        $bs=$pdo->prepare('SELECT status FROM booking WHERE booking_id=:b FOR UPDATE');
        $bs->execute(['b'=>$oldRow['booking_id']]);
        if($bs->fetchColumn()!=='Done') throw new RuntimeException('Catatan hanya dapat dihapus pada booking Done.');
        if(!preg_match('/^PD0[1-5]$/',$rowId)){
            $restore=$pdo->prepare('UPDATE produk SET stok=stok+:q WHERE produk_id=:p');
            $restore->execute(['q'=>$oldRow['jumlah_produk'],'p'=>$oldRow['produk_id']]);
        }
        $del=$pdo->prepare('DELETE FROM produk_digunakan WHERE produkdigunakan_id=:id');
        $del->execute(['id'=>$rowId]);
        $pdo->commit();
        bm_flash('Catatan produk dihapus; stok yang dikelola aplikasi dikembalikan.');
    }

    if($a==='use_product'){
        $detail=$_POST['detail']??'';
        $product=$_POST['product']??'';
        $qty=(int)($_POST['qty']??0);
        if($qty<1) throw new RuntimeException('Jumlah produk minimal 1.');
        $pdo->beginTransaction();
        $d=$pdo->prepare('SELECT db.booking_id FROM detail_booking db WHERE db.detailbooking_id=:id FOR UPDATE');
        $d->execute(['id'=>$detail]);
        $booking=$d->fetchColumn();
        if(!$booking) throw new RuntimeException('Detail layanan tidak ditemukan.');
        $b=$pdo->prepare('SELECT status FROM booking WHERE booking_id=:id FOR UPDATE');
        $b->execute(['id'=>$booking]);
        if($b->fetchColumn()!=='Done') throw new RuntimeException('Produk hanya boleh dicatat pada booking berstatus Done.');
        $lock=$pdo->prepare('SELECT stok FROM produk WHERE produk_id=:id FOR UPDATE');
        $lock->execute(['id'=>$product]);
        $stock=$lock->fetchColumn();
        if($stock===false||(int)$stock<$qty) throw new RuntimeException('Stok produk tidak mencukupi.');
        $upd=$pdo->prepare('UPDATE produk SET stok=stok-:q WHERE produk_id=:id');
        $upd->execute(['q'=>$qty,'id'=>$product]);
        $pid=bm_id($pdo,'produk_digunakan','produkdigunakan_id','PD',2,15);
        $ins=$pdo->prepare('INSERT INTO produk_digunakan(produkdigunakan_id,detailbooking_id,produk_id,jumlah_produk) VALUES(:id,:d,:p,:q)');
        $ins->execute(['id'=>$pid,'d'=>$detail,'p'=>$product,'q'=>$qty]);
        $pdo->commit();
        bm_flash('Produk digunakan tersimpan dan stok berkurang.');
    }
});

$sql="SELECT b.booking_id,b.waktu_booking,b.status,p.nama_pelanggan,c.nama_cabang,s.nama_staff AS kapster,COALESCE(SUM(d.subtotal),0) AS total FROM booking b JOIN pelanggan p ON p.pelanggan_id=b.pelanggan_id JOIN cabang c ON c.cabang_id=b.cabang_id JOIN staff s ON s.staff_id=b.staffkapster_id LEFT JOIN detail_booking d ON d.booking_id=b.booking_id";
$params=[];
if($q!==''){
    $sql.=' WHERE b.booking_id ILIKE :q1 OR p.nama_pelanggan ILIKE :q2 OR b.status ILIKE :q3';
    $params['q1']='%'.$q.'%';
    $params['q2']='%'.$q.'%';
    $params['q3']='%'.$q.'%';
}
$sql.=' GROUP BY b.booking_id,p.nama_pelanggan,c.nama_cabang,s.nama_staff ORDER BY b.waktu_booking DESC';
$st=$pdo->prepare($sql);
$st->execute($params);
$rows=$st->fetchAll();
$details=$pdo->query('SELECT db.detailbooking_id,db.booking_id,b.status,l.nama_layanan,db.subtotal FROM detail_booking db JOIN booking b ON b.booking_id=db.booking_id JOIN layanan l ON l.layanan_id=db.layanan_id ORDER BY db.booking_id,db.detailbooking_id')->fetchAll();
$used=$pdo->query('SELECT pd.produkdigunakan_id,pd.produk_id,p.nama_produk,pd.jumlah_produk,db.booking_id AS parent_booking,db.detailbooking_id,l.nama_layanan FROM produk_digunakan pd JOIN produk p ON p.produk_id=pd.produk_id JOIN detail_booking db ON db.detailbooking_id=pd.detailbooking_id JOIN layanan l ON l.layanan_id=db.layanan_id ORDER BY pd.produkdigunakan_id')->fetchAll();

bm_layout_start('Manajemen Booking','Booking');
?>
<section class="panel bm-panel">
    <div class="panel-heading"><div><p class="eyebrow">NEW APPOINTMENT</p><h2>Buat booking</h2></div></div>
    <form method="post" class="bm-form bm-form-grid">
        <?=bm_hidden()?> <input type="hidden" name="action" value="create">
        <label>Pelanggan<select required name="pelanggan"><option value="">Pilih pelanggan</option><?php foreach($customers as $r):?><option value="<?=e($r['pelanggan_id'])?>"><?=e($r['nama_pelanggan'].' ('.$r['pelanggan_id'].')')?></option><?php endforeach;?></select></label>
        <label>Cabang<select required name="cabang"><option value="">Pilih cabang</option><?php foreach($branches as $r):?><option value="<?=e($r['cabang_id'])?>"><?=e($r['nama_cabang'])?></option><?php endforeach;?></select></label>
        <label>Kapster<select required name="kapster"><option value="">Pilih kapster</option><?php foreach($kapsters as $r):?><option value="<?=e($r['staff_id'])?>"><?=e($r['nama_staff'].' — '.$r['cabang_id'])?></option><?php endforeach;?></select></label>
        <label>Layanan<select required name="layanan"><option value="">Pilih layanan</option><?php foreach($services as $r):?><option value="<?=e($r['layanan_id'])?>"><?=e($r['nama_layanan'].' — '.rupiah($r['harga_layanan']))?></option><?php endforeach;?></select></label>
        <label>Waktu booking<input required type="datetime-local" name="waktu" min="<?=e(date('Y-m-d\TH:i'))?>" step="60"></label>
        <button class="button button-dark">Buat booking Pending</button>
    </form>
    <p class="bm-note">Jam mulai booking tersedia setiap hari pukul 10.00–20.00 WIB. Waktu yang sudah lewat ditolak, sedangkan waktu saat ini diperbolehkan. Pemeriksaan bentrok memakai booking Pending/Confirmed.</p>
</section>

<section class="panel bm-panel">
    <div class="panel-heading"><div><p class="eyebrow">APPOINTMENTS</p><h2>Daftar booking</h2></div><span class="muted"><?=count($rows)?> booking</span></div>
    <form class="bm-search" method="get"><input name="q" value="<?=e($q)?>" placeholder="Cari ID, pelanggan, atau status"><button class="button button-dark">Cari</button></form>
    <div class="table-wrap"><table>
        <thead><tr><th>ID</th><th>Pelanggan</th><th>Cabang</th><th>Kapster</th><th>Waktu</th><th>Layanan</th><th>Status & aksi</th></tr></thead>
        <tbody>
        <?php foreach($rows as $r):?>
            <tr>
                <td><?=e($r['booking_id'])?></td><td><?=e($r['nama_pelanggan'])?></td><td><?=e($r['nama_cabang'])?></td><td><?=e($r['kapster'])?></td>
                <td><?=e(date('d/m/Y H:i',strtotime($r['waktu_booking'])))?></td><td><?=e(rupiah($r['total']))?></td>
                <td>
                    <strong><?=e($r['status']??'—')?></strong>
                    <?php if($r['status']==='Pending'||$r['status']==='Confirmed'):?>
                        <form method="post" class="bm-status-form">
                            <?=bm_hidden()?> <input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=e($r['booking_id'])?>">
                            <select name="status"><?php if($r['status']==='Pending'):?><option value="Confirmed">Confirm</option><option value="Cancelled">Cancel</option><?php else:?><option value="Done">Tandai Done</option><?php endif;?></select>
                            <button class="button button-small button-outline">Ubah</button>
                        </form>
                    <?php endif;?>
                    <?php if(in_array($r['status'],['Pending','Cancelled','Confirmed'],true)):?>
                        <form method="post" class="bm-inline">
                            <?=bm_hidden()?>
                            <input type="hidden" name="action" value="delete_booking">
                            <input type="hidden" name="id" value="<?=e($r['booking_id'])?>">
                            <button type="submit" class="text-action text-action-danger">Hapus Booking</button>
                        </form>
                    <?php endif;?>
                </td>
            </tr>
        <?php endforeach;?>
        </tbody>
    </table></div>
    <p class="bm-note">Booking Pending, Cancelled, dan Confirmed dapat dihapus jika belum memiliki pembayaran, ulasan, atau catatan produk digunakan. Booking Done tidak dapat dihapus.</p>
</section>

<section class="panel bm-panel">
    <div class="panel-heading"><div><p class="eyebrow">ADD SERVICE</p><h2>Tambah layanan ke booking</h2></div></div>
    <form method="post" class="bm-form bm-form-grid">
        <?=bm_hidden()?> <input type="hidden" name="action" value="add_service">
        <label>Booking Pending/Confirmed<select name="booking" required><option value="">Pilih booking</option><?php foreach($rows as $r): if(in_array($r['status'],['Pending','Confirmed'],true)):?><option value="<?=e($r['booking_id'])?>"><?=e($r['booking_id'].' — '.$r['nama_pelanggan'])?></option><?php endif; endforeach;?></select></label>
        <label>Layanan<select name="service" required><option value="">Pilih layanan</option><?php foreach($services as $r):?><option value="<?=e($r['layanan_id'])?>"><?=e($r['nama_layanan'].' — '.rupiah($r['harga_layanan']))?></option><?php endforeach;?></select></label>
        <button class="button button-dark">Tambah layanan</button>
    </form>
</section>

<section class="panel bm-panel">
    <div class="panel-heading"><div><p class="eyebrow">SERVICE DETAILS</p><h2>Rincian layanan booking</h2></div></div>
    <div class="table-wrap"><table><thead><tr><th>ID Detail</th><th>Booking</th><th>Layanan</th><th>Subtotal</th></tr></thead><tbody>
        <?php foreach($details as $r):?><tr><td><?=e($r['detailbooking_id'])?></td><td><?=e($r['booking_id'])?></td><td><?=e($r['nama_layanan'])?></td><td><?=e(rupiah($r['subtotal']))?></td></tr><?php endforeach;?>
    </tbody></table></div>
</section>


<section class="panel bm-panel">
    <div class="panel-heading"><div><p class="eyebrow">PRODUCT CONSUMPTION</p><h2>Catat produk digunakan</h2></div></div>
    <form method="post" class="bm-form bm-form-grid">
        <?=bm_hidden()?> <input type="hidden" name="action" value="use_product">
        <label>Detail layanan dari booking Done<select name="detail" required><option value="">Pilih detail layanan</option><?php foreach($details as $r): if($r['status']==='Done'):?><option value="<?=e($r['detailbooking_id'])?>"><?=e($r['booking_id'].' — '.$r['nama_layanan'].' ('.$r['detailbooking_id'].')')?></option><?php endif; endforeach;?></select></label>
        <label>Produk<select name="product" required><option value="">Pilih produk</option><?php foreach($products as $r):?><option value="<?=e($r['produk_id'])?>" <?=((int)$r['stok']<1)?'disabled':''?>><?=e($r['nama_produk'].' (stok '.$r['stok'].')')?></option><?php endforeach;?></select></label>
        <label>Jumlah<input type="number" name="qty" min="1" value="1" required></label>
        <button class="button button-dark">Simpan penggunaan</button>
    </form>
    <p class="bm-note">Pengurangan stok dan pencatatan produk dilakukan dalam satu transaksi database. Produk digunakan tidak menambah tagihan layanan.</p>
</section>

<section class="panel bm-panel">
    <div class="panel-heading"><div><p class="eyebrow">PRODUCT USAGE HISTORY</p><h2>Produk yang digunakan</h2></div><span class="muted"><?=count($used)?> catatan</span></div>
    <div class="table-wrap"><table><thead><tr><th>ID</th><th>Booking / detail layanan</th><th>Produk</th><th>Jumlah</th><th>Aksi</th></tr></thead><tbody>
        <?php foreach($used as $r):?>
            <tr>
                <td><?=e($r['produkdigunakan_id'])?></td><td><?=e($r['parent_booking'].' / '.$r['nama_layanan'].' ('.$r['detailbooking_id'].')')?></td><td><?=e($r['nama_produk'])?></td><td><?=e($r['jumlah_produk'])?></td>
                <td>
                    <form method="post" class="bm-inline">
                        <?=bm_hidden()?> <input type="hidden" name="action" value="update_product"><input type="hidden" name="row_id" value="<?=e($r['produkdigunakan_id'])?>">
                        <select name="product"><?php foreach($products as $p):?><option value="<?=e($p['produk_id'])?>" <?=($p['produk_id']===$r['produk_id'])?'selected':''?>><?=e($p['nama_produk'])?></option><?php endforeach;?></select>
                        <input class="bm-qty" type="number" min="1" name="qty" value="<?=e($r['jumlah_produk'])?>"><button class="button button-small button-outline">Simpan</button>
                    </form>
                    <form method="post" class="bm-inline">
                        <?=bm_hidden()?> <input type="hidden" name="action" value="delete_product"><input type="hidden" name="row_id" value="<?=e($r['produkdigunakan_id'])?>"><button class="text-action text-action-danger">Hapus</button>
                    </form>
                </td>
            </tr>
        <?php endforeach;?>
    </tbody></table></div>
    <p class="bm-note">Catatan PD01–PD05 adalah data lama yang tidak pernah mengurangi stok melalui aplikasi; menghapusnya tidak akan menambah stok.</p>
</section>

<?php bm_layout_end('Status booking mengikuti alur Pending → Confirmed → Done atau Pending → Cancelled. Booking Pending, Cancelled, dan Confirmed dapat dihapus jika tidak memiliki transaksi terkait; Done tidak dapat dihapus.'); ?>
