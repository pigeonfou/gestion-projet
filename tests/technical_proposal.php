<?php
require __DIR__.'/../includes/cdc_validation.php';
require __DIR__.'/../includes/cdc_pdf.php';
function proposalCheck(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$specs=emptySpecs();
$specs['fonctions']=[
    ['id'=>'S.F.1','description'=>'Mesurer'],
    ['id'=>'S.F.2','description'=>'Protéger'],
    ['id'=>'S.F.3','description'=>'Informer'],
];
$specs['specs_techniques']=[
    ['id'=>'S.T.1.1','sf'=>'S.F.1','description'=>'Capteur'],
    ['id'=>'S.T.2.1','sf'=>'S.F.2','description'=>'   '],
    ['id'=>'S.T.9.1','sf'=>'S.F.9','description'=>'Orpheline'],
];
proposalCheck(array_column(studyFunctionsWithoutSolution($specs),'id')===['S.F.2','S.F.3'],'Blank and absent technical solutions require confirmation');
$cdc=cdcValidationScope($specs,1);
$proposal=cdcValidationScope($specs,2);
$hash=cdcGeneratedPdfHash(1,'Projet',$proposal,[]);
proposalCheck($hash===cdcGeneratedPdfHash(1,'Projet',cdcValidationScope($specs,2),[]),'Unchanged proposal retains its version');
$specs['specs_techniques'][0]['description']='Nouveau capteur';
proposalCheck($hash!==cdcGeneratedPdfHash(1,'Projet',cdcValidationScope($specs,2),[]),'Study edit creates a new proposal version');
proposalCheck($cdc===cdcValidationScope($specs,1),'Study edit preserves the CDC version');
proposalCheck($hash!==cdcGeneratedPdfHash(1,'Projet',$cdc,[]),'CDC and proposal versions are separate');
$text=generateCahierText($proposal,'Projet');
proposalCheck(str_starts_with($text,'Proposition Technique'),'Proposal text title');
$pdf=cdcBuildPdf($text,'Projet','Proposition Technique');
proposalCheck(str_contains($pdf,'(Proposition Technique) Tj'),'Proposal PDF page heading');
echo "Proposition Technique: coverage, titles and independent content versions OK\n";
