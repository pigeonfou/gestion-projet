<?php
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/cdc_validation.php';
require_once __DIR__.'/includes/meeting_tables.php';

requerirConnexion();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
$projectId = filter_var($_GET['projet_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$step = $_GET['step'] ?? '';
$format = $_GET['format'] ?? '';
if (!$projectId || !in_array($step, ['1', '2'], true) || !in_array($format, ['actuel', 'tableaux'], true)) {
    http_response_code(400);
    exit('Paramètres de comparaison non valides.');
}
requerirAccesProjet($projectId, false);

$q = getDB()->prepare('SELECT p.nom, c.id AS cahier_id FROM projets p JOIN cahiers c ON c.projet_id=p.id WHERE p.id=?');
$q->execute([$projectId]);
$row = $q->fetch();
if (!$row) {
    http_response_code(404);
    exit('Aucun cahier des charges enregistré pour ce projet.');
}

try {
    $project = (string)$row['nom'];
    $cahier = (int)$row['cahier_id'];
    $specs = cdcValidationScope(loadSpecs($cahier), (int)$step);
    $milestones = loadJalons($cahier);
    $version = cdcGeneratedPdfHash($projectId, $project, $specs, $milestones);
    $pdf = $format === 'tableaux'
        ? cdcBuildMeetingTables($specs, $project, $milestones, $version)
        : cdcBuildMeetingDocument($specs, $project, $milestones, $version);
} catch (Throwable $e) {
    error_log('OddWorks aperçu PDF projet '.$projectId.': '.$e->getMessage());
    http_response_code(500);
    exit('Impossible de générer cet aperçu PDF.');
}

$name = ($step === '1' ? 'CDC' : 'Proposition_Technique').'_P'.$projectId.'_'.$format.'.pdf';
header('Content-Type: application/pdf');
header('Content-Length: '.strlen($pdf));
header('Content-Disposition: inline; filename="'.$name.'"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf;
