<?php
// Reuse the guarded, isolated analysis fixture; never loads the Laragon business database.
ob_start();require __DIR__.'/stock-analysis-fixture.php';$base=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
$user=\App\Models\User::factory()->create(['role'=>'worker','email'=>'product-pdf-'.bin2hex(random_bytes(5)).'@example.test','password'=>\Illuminate\Support\Facades\Hash::make('browser-test-password')]);
$user->addWarehouseMembership($base['target'],['supervisor']);$base['supervisor']=$user->email;
echo json_encode($base,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
