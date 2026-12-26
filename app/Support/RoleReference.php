<?php

namespace App\Support;

use App\Models\{User, WarehouseMembership};

/** Read-only documentation. Never use these descriptions to authorize an operation. */
final class RoleReference
{
    public const COLORS = ['admin'=>'#4f46e5', 'manager'=>'#0d9488', 'worker'=>'#0284c7'];
    public const STATES = ['allowed'=>'Engedélyezett', 'conditional'=>'Feltételes jogosultság', 'denied'=>'Nem engedélyezett'];

    /** Same descriptions, without internal implementation references. */
    public static function publicGroups(): array
    {
        return array_map(fn ($group) => array_replace($group, ['rows'=>array_map(fn ($row)=>array_diff_key($row,array_flip(['source','rule'])), $group['rows'])]), self::groups());
    }

    public static function groups(): array
    {
        $groups = [
            'administration'=>['Rendszeradminisztráció', [
                ['users.read','Felhasználók, hozzáférések és szerepkörök megtekintése','admin','routes/web.php; AccessOverviewController::__invoke; RoleOverviewController::__invoke'],
                ['roles.help','Közös szerepkör-súgó és saját hozzáférés megtekintése','common','RoleHelpController'],
                ['warehouse.coworkers','Helyi munkatársak névsorának olvasása','configuration','WarehouseCoworkerController','Adminisztrátor vagy az érintett raktárban felügyelői képességgel rendelkező raktárvezető; ez nem felhasználókezelés.'],
                ['users.write','Fiók létrehozása, szerkesztése, globális szerepkör és tagság kezelése','admin','UserAccess::create, update'],
                ['users.state','Inaktiválás és újraaktiválás','admin','UserAccess::setActive','A saját fiók inaktiválása és az utolsó használható adminisztrátor elvesztése védett.'],
                ['users.force-password','Biztonsági jelszócsere kikényszerítése','admin','UserAccess::forcePassword','Friss adminisztrátori jelszómegerősítés, indok és verzióellenőrzés; az utolsó használható admin védett.'],
                ['users.password','Első jelszóbeállító hivatkozás küldése','admin','UserAccess::sendPasswordLink', 'Aktív célfiók, beállított kézbesítő levelező és verzióellenőrzés szükséges.'],
            ]],
            'master'=>['Törzsadatok', [
                ['products','Termékek és csomagolások megtekintése','common','routes/web.php: products.index, products.show'],
                ['products.write','Termékek, árak, minimumok és csomagolások kezelése','management','GuardBusinessWrites; ProductController'],
                ['partners','Partnerek megtekintése','common','routes/web.php: partners.index'],
                ['partners.write','Partnerek létrehozása, módosítása, archiválása és törlése','management','GuardBusinessWrites; PartnerController'],
                ['categories','Kategóriakatalógus és hierarchia megtekintése','common','CategoryController::index'],
                ['categories.write','Kategóriák és globális minimumok kezelése','management','GuardBusinessWrites; CategoryController'],
                ['warehouses','Jogosult raktárak operatív megtekintése','local-read','BusinessReadAccess::warehouseIds; WarehouseListing'],
                ['warehouses.create','Raktár létrehozása','management','GuardBusinessWrites; WarehouseController::store'],
                ['values.read','Árak, értékek és pénzügyi mezők olvasása','management','BusinessReadProjection; BusinessReadAccess::values'],
                ['partners.contacts','Partnerkapcsolattartók teljes címtárának olvasása','management','BusinessReadProjection; PartnerListing'],
                ['warehouses.configure','Raktáradatok szerkesztése és raktár törlése','configuration','GuardBusinessWrites; BusinessWritePolicy::configuration','Adminisztrátor vagy raktárvezető és az érintett raktárban felügyelői képesség.'],
                ['locations.read','Tárolóhelyek, állványok és tervrajz megtekintése','local-read','routes/web.php: warehouses.locations.index, warehouses.floor-plan.show'],
                ['locations.write','Tárolóhelyek, állványok és tervrajz módosítása','configuration','routes/web.php: warehouses.locations.store, warehouses.floor-plan.update'],
                ['vehicles.read','Járműtörzs megtekintése','fleet','BusinessReadAccess::fleet; VehicleController::index', 'Adminisztrátor és raktárvezető: teljes flotta, tagság nélkül is. Raktáros: helyi kitárolási joggal csak aktív járművek. A fuvaradatok külön raktári hatókört követnek.'],
                ['vehicles.write','Járműtörzs létrehozása, szerkesztése, aktiválása és inaktiválása','management','VehicleRegistry::authorizeManage'],
            ]],
            'inventory'=>['Készletkezelés', [
                ['stock.read','Helyi készlet- és készletmozgás-nézetek','local-read','routes/web.php: stock.index, movements.index'],
                ['stock.in','Manuális bevételezés','receive','InventoryService::authorizeMovement; routes/web.php: movements.store', 'A bevételezett áru védett, betárolásra váró készlet lehet; a betárolás külön átvételi jogot igényel.'],
                ['stock.out','Manuális kiadás, több forráshelyről is','pick','TransferIntentPolicy::authorizeManualIssue', 'A kiadási raktár kitárolási joga, friss készlet- és forrásellenőrzés szükséges.'],
                ['stock.return','Vevői visszáru rögzítése','receive','GuardBusinessWrites; InventoryService::recordReturn','Az eredeti mozgás raktárában átvételi képesség és visszaküldhető mennyiség szükséges.'],
                ['stock.supplier-return','Beszállítói visszáru rögzítése','pick','GuardBusinessWrites; InventoryService::recordReturn','Az eredeti mozgás raktárában kitárolási képesség; a foglalt, védett és tárhelyhez rendelt készlet nem kerülhető meg.'],
                ['stock.quality','Elkülönített visszáru minősítése és selejtezése','supervise','ReturnQualityController::process; InventoryService::processReturnQuality', 'Minősíthető vevői visszáru, indoklás, mennyiségi és selejtezés-megerősítési szabályok.'],
                ['stock.minimum','Helyi készletminimum kezelése','configuration','routes/web.php: stock.minimum'],
            ]],
            'tasks'=>['Raktári feladatok', [
                ['tasks.pick','Kitárolási feladat megtekintése és végrehajtása','pick','TransferIntentPolicy::viewPickingTask, executePickingTask', 'A feladat forrásraktárában kitárolási jog szükséges.'],
                ['tasks.receive','Célraktári áruátvétel','receive','ShipmentPolicy::receiveStop, receiveInWarehouse', 'A megálló célraktárában átvételi jog szükséges.'],
                ['tasks.putaway','Manuálisan vagy fuvarral átvett áru betárolása','receive','ShipmentPolicy::putawayInWarehouse; ManualReceiptPutawayService::authorize', 'Az áru célraktárában átvételi jog, szabad kapacitás és megfelelő munkafolyamat szükséges.'],
                ['tasks.relocate','Belső áthelyezés, tárhelyhez rendelés és felszabadítás','operate','WarehouseRelocationPolicy::authorize; WarehouseLocationController::place, release'],
                ['tasks.load.read','Terhelési adatok és eltérések megtekintése','operate','WarehouseLoadVerificationPolicy::read'],
                ['tasks.load.verify','Terhelésellenőrzés rögzítése és felügyelői rendezés','supervise','WarehouseLoadVerificationPolicy::verify'],
            ]],
            'transport'=>['Átmozgatások és fuvarok', [
                ['intent.read','Átmozgatási igények megtekintése','intent-view','TransferIntentPolicy::visibleTo, view', 'Saját kezdeményezésű igény vagy forrásoldali kitárolási / céloldali átvételi jog. A lista rekordjai szűrtek.'],
                ['intent.create','Átmozgatási igény létrehozása','request','TransferIntentPolicy::create', 'Igénylési jog a forrás- vagy a célraktárban.'],
                ['intent.approve','Igény jóváhagyása vagy elutasítása','supervise','TransferIntentPolicy::approve, reject', 'Felügyelői jog az igény forrásraktárában.'],
                ['intent.prepare','Forrásfoglalás, feloldás és kitárolási feladat kiadása','supervise','TransferIntentPolicy::reserveStock, releaseStock, createPickingTask', 'Felügyelői jog a forrásraktárban.'],
                ['intent.cancel','Igény visszavonása','intent-view','TransferIntentPolicy::cancel, availableActions', 'Kezdeményező a megengedett állapotban, vagy forrásraktári felügyelő. A tranzakció állapota tovább szűkít.'],
                ['shipment.read','Fuvarterv és rakomány megtekintése','pick','ShipmentPolicy::viewPlan', 'A fuvar induló raktárában kitárolási jog. A címzett külön átvételi munkafelületet kap.'],
                ['shipment.plan','Fuvartervezés, igények hozzárendelése, megállósorrend','supervise','ShipmentPolicy::createPlan, managePlan', 'Felügyelői jog az induló raktárban; csak megfelelő tervezet szerkeszthető.'],
                ['shipment.dispatch','Rakomány jóváhagyása és fuvarfeladás','supervise','ShipmentPolicy::dispatchPlan', 'Induló raktári felügyelet; teljes összekészítés, érvényes rakomány- és járműadatok is szükségesek.'],
                ['legacy.start','Régi önálló átmozgatás indítása / visszavonása','supervise','InventoryTransferPolicy::start, cancel', 'Forrásraktári felügyelő; eltér a 2.0-s igény- és fuvarfolyamattól.'],
                ['legacy.complete','Régi önálló átmozgatás átvétele','receive','InventoryTransferPolicy::complete'],
                ['legacy.shipment.cancel','Régi szállítmány visszavonása','supervise','ShipmentService::cancel; ShipmentPolicy::managePlan','Csak a régi szállítmányfolyamatban és a megengedett állapotban; nem a 2.0-s fuvar visszavonása.'],
            ]],
            'analysis'=>['Elemzések és dokumentumok', [
                ['analysis.stock','Helyi mennyiségi készletstatisztika és hiányok','local-read','StockAnalysisScope::__construct', 'Érvényes tagsági raktárak; a worker kizárólag mennyiségi adatot kap.'],
                ['analysis.network','Hálózati vezetői összesítés','management','StockAnalysisScope; BusinessReadAccess::network','Összesített készlet-, érték-, forgalmi és kapacitásmutatók; nem biztosít idegen raktári lefúrást.'],
                ['analysis.global','Globális termékminimumok és hiányok','management','StockShortages::__construct'],
                ['analysis.product','Mennyiségi termékstatisztika','quantity-analysis','ProductAnalysisController; StockAnalysisScope::__construct'],
                ['analysis.abc','Értékalapú termékstatisztika és ABC-elemzés','management','BusinessReadContext; ProductAnalysisController'],
                ['analysis.partner','Helyi partnerforgalmi elemzés','local-management','PartnerAnalysisController; StockAnalysisScope::__construct','Adminisztrátor vagy raktárvezető érvényes tagsági raktárai; nincs hálózati partnerlista.'],
                ['analysis.category','Mennyiségi kategóriastatisztika','quantity-analysis','routes/web.php: categories.statistics'],
                ['analysis.warehouse','Operatív raktári készlet- és kapacitásstatisztika','local-read','routes/web.php: warehouses.statistics, warehouses.inventory-pdf'],
                ['documents.inventory','Helyi készlet- és mozgáskimutatások, PDF-ek','local-read','routes/web.php: export.inventory, export.movements, reports.stock'],
                ['documents.stock-statistics','Készletstatisztika PDF','local-read','ReportPdfController::stockStatistics; StockAnalysisScope','A képernyővel azonos helyi mennyiségi adatok; vezetőnek külön hálózati összesítés. Hálózati nézetben nincs idegen raktári készletsor-export; értékadat csak vezetőnek.'],
                ['documents.stock-shortages','Készlethiány-kimutatás PDF','local-read','ReportPdfController::stockShortages; StockShortages','Helyi minimumok a jogosult raktárakban; globális termékminimum kizárólag vezetőnek, külön hálózati nézetben.'],
                ['documents.replenishment','Utánpótlási javaslatok PDF','receive','ReportPdfController::replenishment; StockAnalysisController::replenishmentData','Átvételi képesség a célraktárban. Kizárólag olvasásra jogosult forrásraktárak; a célhoz kötött idegen elérhetőségi kivétel nem ad exportjogot. Külön alternatívák, nem kombinált foglalási terv.'],
                ['documents.product-statistics','Termékstatisztika PDF','quantity-analysis','ReportPdfController::productStatistics; ProductAnalysisController::analysisData','Helyi felügyelő raktárosnak mennyiségi; vezetőnek helyi vagy hálózati termékösszesítés, érték és opcionális ABC. Nincs idegen raktári készletsor-export.'],
                ['documents.partner-statistics','Partnerstatisztika PDF','local-management','ReportPdfController::partnerStatistics; StockAnalysisScope','Vezetői, kizárólag helyi jogosult partnerforgalom; nincs hálózati partnerlista vagy személyes címtár-export.'],
                ['documents.product-abc','ABC-elemzés PDF','management','ReportPdfController::productAbc; AbcClassification','Vezetői értékelemzés, a teljes elemzési halmazon; keresés, osztályszűrés és lapozás nem sorol újra.'],
                ['documents.category','Kategóriastatisztika PDF','quantity-analysis','routes/web.php: reports.category'],
                ['documents.quality','Minősítési munkalista PDF','operate','BusinessReadContext; ReturnQualityListing'],
                ['documents.intent','Igénylista PDF','intent-view','ReportPdfController::intents; TransferIntentPolicy::visibleTo', 'Az igénylista saját, szerveroldali rekordhatókörét követi.'],
                ['documents.pick','Kitárolási munkalap PDF','pick','ReportPdfController::picking; TransferIntentPolicy::viewPickingTask'],
                ['documents.receipt','Átvételi és betárolási munkalapok PDF','receive','ReportPdfController::receiving, putaway, manualPutaway', 'A megálló vagy tétel célraktárában átvételi jog.'],
                ['documents.manifest','Teljes fuvar rakodólistája PDF','pick','ReportPdfController::manifest; ShipmentPolicy::viewPlan', 'Forrásoldali fuvarmegtekintés; nem a címzett saját átvételi lapja.'],
                ['documents.transfer','Régi önálló átmozgatás PDF-bizonylata','intent-view','ExportController::transferPdf; InventoryTransferPolicy::view','Forrásoldali kitárolási vagy céloldali átvételi jogosultság.'],
            ]],
        ];
        $result=[];
        foreach ($groups as $key=>[$title,$rows]) {
            $items=[];
            foreach ($rows as $definition) {
                [$id,$label,$rule,$source]=$definition;
                $note=$definition[4] ?? '';
                $states=[];
                foreach (User::ROLES as $role=>$roleLabel) {
                    $state=$role==='admin' || $rule==='common' || (in_array($rule,['management','fleet'],true) && $role==='manager') ? 'allowed'
                        : ((in_array($rule,['admin','management'],true) || (in_array($rule,['configuration','local-management'],true) && $role!=='manager')) ? 'denied' : 'conditional');
                    $condition=$state==='conditional' ? ($note ?: match($rule) {
                        'configuration'=>'Raktárvezetői szerepkör és felügyelői képesség az érintett raktárban.',
                        'local-read'=>'Érvényes helyi tagság az érintett raktárban; ár- és értékadat csak adminisztrátor és raktárvezető számára.',
                        'local-management'=>'Raktárvezető és érvényes helyi tagság; kizárólag a jogosult raktári forgalom.',
                        'quantity-analysis'=>'Raktárvezető: saját tagsági raktárak vagy külön hálózati összesítés. Raktáros: kizárólag helyi felügyelőként elérhető raktárak, értékadat nélkül.',
                        'intent-view'=>'Saját igény vagy megfelelő forrás-/célraktári jog és megengedett üzleti állapot.',
                        default=>WarehouseMembership::CAPABILITIES[$rule]['label'].' a művelet raktárában.',
                    }) : '';
                    $states[$role]=['state'=>$state,'label'=>self::STATES[$state],'condition'=>$condition];
                }
                $items[] = compact('id','label','rule','source','note','states');
            }
            $result[]=['key'=>$key,'title'=>$title,'rows'=>$items];
        }
        return $result;
    }
}
