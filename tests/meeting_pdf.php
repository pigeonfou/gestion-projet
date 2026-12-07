<?php
require_once __DIR__.'/../includes/cdc_pdf.php';
require_once __DIR__.'/../includes/cdc_validation.php';
require_once __DIR__.'/../includes/meeting_document.php';
require_once __DIR__.'/../includes/meeting_tables.php';

$specs=emptySpecs();
$specs['objectifs']='Concevoir une station de mesure destinée au laboratoire. Comparer les solutions et lever les points ouverts lors de la revue technique.';
$specs['resultats_attendus']='Installation sur site et certification finale.';
$specs['cas_usage']="Alimentation 24 V. Fonctionnement local.\nLes données doivent rester disponibles après redémarrage.";
$specs['profils_utilisateurs']='Techniciens de laboratoire et maintenance.';
$specs['delais']='Prototype attendu sous huit semaines après accord.';
$specs['livrables_attendus']='Prototype, schémas, nomenclature, logiciel, dossier de tests et notice de maintenance.';
$specs['decision_cibles']=['budget'=>3500,'quantite'=>2,'taxe'=>'HT','delai'=>56,'charge'=>12,'perimetre'=>'Deux prototypes, hors certification.'];
$names=['Mesurer la température','Protéger l’alimentation','Présenter les résultats','Exporter les mesures'];
foreach ($names as $i=>$name) {
    $id='S.F.'.($i+1);
    $specs['fonctions'][]=['id'=>$id,'description'=>$name,'domaine'=>$i<2?'Électronique':'Logiciel','indicateur'=>'Obligatoire',
        'criteres'=>'Critère mesurable à examiner avec les participants. Écart maximal visé de 0,5 %.',
        'notes'=>$i===2?'Le protocole d’affichage doit être confirmé.':'Compatibilité et méthode de vérification à discuter.'];
    if ($i===3) continue;
    foreach (['Matériel','PCB','Logiciel'] as $j=>$type) {
        $specs['specs_techniques'][]=[
            'id'=>'S.T.'.($i+1).'.'.($j+1),'sf'=>$id,'uid'=>str_repeat(dechex($i*3+$j+1),32),
            'description'=>['Module existant intégré au prototype','Carte spécifique avec protection et connectique','Acquisition et supervision locale'][$j],
            'type'=>$type,'quantite'=>2,'cout_unitaire'=>$i===1?null:125.5,'cout_unitaire_inconnu'=>$i===1,
            'cout_taxe'=>$i===2?'TTC':'HT','variation'=>$j===1?'Fort':'Faible','delai_jours'=>$j===2?null:15
        ];
    }
}
$milestones=[['nom'=>'Revue de choix techniques','date_prevue'=>'2027-01-15'],['nom'=>'Livraison du prototype','date_prevue'=>'2027-03-01']];
$directory=sys_get_temp_dir().'/oddworks-meeting-preview';
if (!is_dir($directory) && !mkdir($directory,0700,true)) throw new RuntimeException('Preview directory unavailable');
foreach ([1=>'cdc_reunion',2=>'proposition_technique_reunion'] as $step=>$name) {
    $scope=cdcValidationScope($specs,$step);
    $hash=cdcGeneratedPdfHash(17,'EXEMPLE FICTIF - Station de mesure pour laboratoire',$scope,$milestones);
    $pdf=cdcBuildMeetingDocument($scope,'EXEMPLE FICTIF - Station de mesure pour laboratoire',$milestones,$hash);
    if (!str_starts_with($pdf,'%PDF-1.4') || !str_contains($pdf,'/BaseFont /Helvetica')) throw new RuntimeException('Meeting PDF invalid');
    if ($step===2 && !str_contains($pdf,'POINT OUVERT')) throw new RuntimeException('Uncovered requirement lost');
    if ($step===2 && str_contains($pdf,'cout_unitaire')) throw new RuntimeException('Internal field names exposed');
    file_put_contents($directory.'/'.$name.'.pdf',$pdf);
    $long=$scope;
    $long['fonctions'][0]['description']=str_repeat('Exigence longue avec caractères accentués et limites mesurables. ',35);
    $long['fonctions'][0]['criteres']=str_repeat("Détail long à conserver intégralement, avec vérification en réunion.\n",90)."FIN_CRITERES_SF1";
    $long['fonctions'][0]['notes']=str_repeat('RéférenceTrèsLongueSansEspace',15)."\nFIN_NOTES_SF1";
    $stress=cdcBuildMeetingDocument($long,'EXEMPLE FICTIF - Cas de pagination et de texte long',$milestones,cdcGeneratedPdfHash(18,'Long',$long,$milestones));
    foreach (['FIN_CRITERES_SF1','FIN_NOTES_SF1','Relevé de revue'] as $end) {
        if (!str_contains($stress,cdcPdfLiteral($end))) throw new RuntimeException('Long content truncated');
    }
    file_put_contents($directory.'/'.$name.'_long.pdf',$stress);
    $inTables=cdcBuildMeetingTables($scope,'EXEMPLE FICTIF - Station de mesure pour laboratoire',$milestones,$hash);
    $stressTables=cdcBuildMeetingTables($long,'EXEMPLE FICTIF - Cas de pagination et de texte long',$milestones,$hash);
    foreach ([$inTables,$stressTables] as $tablePdf) {
        if (!str_contains($tablePdf,'/MediaBox [0 0 842 595]') || !str_contains($tablePdf,substr($hash,0,12))) {
            throw new RuntimeException('Wrong landscape format or mismatched content reference');
        }
        foreach (['Mesurer la température','Relevé de revue'] as $label) {
            if ($tablePdf === $stressTables && $label === 'Mesurer la température') continue;
            if (!str_contains($tablePdf,cdcPdfLiteral($label))) throw new RuntimeException('Missing table text: '.$label);
        }
        if ($step===2 && !str_contains($tablePdf,'POINT OUVERT')) throw new RuntimeException('Uncovered S.F. missing from landscape');
        if ($step===1 && str_contains($tablePdf,'Module existant')) throw new RuntimeException('Proposal content in the CDC');
    }
    foreach (['FIN_CRITERES_SF1','FIN_NOTES_SF1'] as $end) {
        if (!str_contains($stressTables,$end)) throw new RuntimeException('Long cell content truncated: '.$end);
    }
    if (substr_count($stressTables,'(Crit') < 2) throw new RuntimeException('Table headers not repeated');
    file_put_contents($directory.'/'.$name.'_tableaux.pdf',$inTables);
    file_put_contents($directory.'/'.$name.'_tableaux_long.pdf',$stressTables);
}
echo "Meeting PDFs: structured estimates, uncovered requirements and long-text pagination OK\n";
