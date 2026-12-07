<?php
require_once __DIR__.'/meeting_document.php';

/** Read-only, landscape alternative to the existing meeting PDF. */
function cdcBuildMeetingTables(array $specs, string $project, array $milestones, string $version): string {
    $proposal = ($specs['_validation_step'] ?? 1) === 2;
    $pdf = new CdcMeetingPdf($proposal ? 'Proposition Technique' : 'Cahier des charges', $project, substr($version, 0, 12), true);
    $value = static fn($v): string => trim((string)$v) !== '' ? (string)$v : 'À préciser';
    $functions = $specs['fonctions'] ?? [];
    $solutions = array_values(array_filter($specs['specs_techniques'] ?? [], static fn($st) => trim((string)($st['description'] ?? '')) !== ''));
    $byUid = array_column($solutions, null, 'uid');
    $byFunction = [];
    foreach ($solutions as $st) $byFunction[(string)($st['sf'] ?? '')][] = $st;

    $pdf->paragraph('Support de réunion de validation technique | Format tableaux', 11, true);
    $pdf->notes('Réunion : date / participants', 1);
    $pdf->section('1. Cadre et besoin');
    $rows = [];
    foreach (['objectifs'=>'Objectifs et contexte','resultats_attendus'=>'Hors périmètre','cas_usage'=>'Contraintes',
        'profils_utilisateurs'=>'Utilisateurs concernés'] as $key => $label) {
        $rows[] = [$label, $value($specs[$key] ?? '')];
    }
    $targets = $specs['decision_cibles'] ?? [];
    if ($targets) {
        $rows[] = ['Périmètre des cibles', $value($targets['perimetre'] ?? '')];
        foreach ([
            'budget' => ['Budget cible', ' € '.($targets['taxe'] ?? 'HT')], 'quantite' => ['Quantité cible', ''],
            'delai' => ['Délai cible', ' jours calendaires'], 'charge' => ['Plafond de charge', ' jours-personnes'],
            'tva' => ['TVA de rapprochement', ' %'],
        ] as $key => [$label, $unit]) {
            if (isset($targets[$key]) && $targets[$key] !== '') $rows[] = [$label, cdcMeetingNumber($targets[$key]).$unit];
        }
    }
    $pdf->table(['Rubrique', 'Informations'], [181, 565], $rows);
    $pdf->section($proposal ? '2. Couverture des exigences' : '2. Exigences fonctionnelles');
    $rows = [];
    foreach ($functions as $sf) {
        $id = (string)($sf['id'] ?? 'S.F.');
        $level = ($sf['indicateur'] ?? '') === 'Obligatoire' ? 'Impératif' : $value($sf['indicateur'] ?? '');
        $rows[] = [
            $id, $value($sf['domaine'] ?? '')."\n".$level, $value($sf['description'] ?? ''),
            $value($sf['criteres'] ?? ''), $value($sf['notes'] ?? ''),
            $proposal ? (empty($byFunction[$id]) ? 'POINT OUVERT : aucune S.T. renseignée' :
                implode(', ', array_column($byFunction[$id], 'id'))) : '',
        ];
    }
    if ($rows) {
        $pdf->table(['Réf.', 'Domaine / niveau', 'Exigence', 'Critères', 'Points à préciser', $proposal ? 'S.T. associées' : 'Notes de réunion'],
            [60, 115, 160, 155, 141, 115], $rows);
    } else {
        $pdf->paragraph('Aucune spécification fonctionnelle renseignée.');
    }

    if ($proposal) {
        $pdf->section('3. Comparaison des solutions techniques');
        $rows = []; $ht = 0.0; $ttc = 0.0; $unknown = 0;
        $functionIds = array_column($functions, 'id');
        $ordered = array_map(static fn($id) => $byFunction[$id] ?? [], $functionIds);
        $ordered[] = array_values(array_filter($solutions, static fn($st) => !in_array($st['sf'] ?? '', $functionIds, true)));
        foreach (array_merge(...$ordered) as $st) {
            $id = (string)($st['id'] ?? 'S.T.');
            $sf = (string)($st['sf'] ?? '');
            $type = (string)($st['type'] ?? 'Matériel');
            $estimate = cdcMeetingEstimate($st);
            $details = (string)$st['description'];
            foreach (['parent_uid' => 'Sous-élément de', 'reference_uid' => 'Référence liée'] as $key => $label) {
                if (!empty($st[$key])) {
                    $linked = $byUid[$st[$key]] ?? null;
                    $details .= "\n".$label.' : '.($linked ? ($linked['id'] ?? 'S.T.').' - '.($linked['description'] ?? '') : 'S.T. non disponible');
                }
            }
            $quantity = '—'; $unit = '—'; $total = '—';
            if ($estimate['costly']) {
                $quantity = rtrim(rtrim(cdcMeetingNumber($estimate['quantity'], 6), '0'), ',');
                $unit = $estimate['unit'] === null ? 'À préciser' : cdcMeetingNumber($estimate['unit'], 3).' € '.$estimate['tax'];
                $total = $estimate['total'] === null ? 'À préciser' : cdcMeetingNumber($estimate['total']).' € '.$estimate['tax'];
                if ($estimate['total'] === null) $unknown++;
                elseif ($estimate['tax'] === 'TTC') $ttc += $estimate['total'];
                else $ht += $estimate['total'];
            } else {
                $details .= $type === 'S.T.x.x' ? "\nCoût porté par la référence." : "\nRéalisation interne, sans coût direct saisi.";
            }
            $rows[] = [
                $id."\n".(in_array($sf, $functionIds, true) ? $sf : ('S.F. à préciser'.($sf !== '' ? ' : '.$sf : ''))),
                $type, $details, $quantity, $unit, $total,
                $type === 'S.T.x.x' ? '—' : $estimate['delay'],
                $type === 'S.T.x.x' ? '—' : $value(normalizeEstimationVariation($st['variation'] ?? '')),
            ];
        }
        if ($rows) {
            $pdf->table(['S.T. / S.F.', 'Type', 'Solution / liens', 'Qté', 'Coût unit.', 'Total', 'Délai', 'Risque'],
                [77, 80, 227, 41, 90, 90, 70, 71], $rows);
            $pdf->table(['Sous-total connu HT', 'Sous-total connu TTC', 'Coûts à préciser'], [249, 249, 248],
                [[cdcMeetingNumber($ht).' €', cdcMeetingNumber($ttc).' €', (string)$unknown]]);
        } else {
            $pdf->paragraph('Aucune solution technique renseignée.');
        }
    }
    $pdf->section(($proposal ? '4.' : '3.').' Planning et livrables');
    $rows = [['Délais', $value($specs['delais'] ?? '')], ['Livrables', $value($specs['livrables_attendus'] ?? '')]];
    foreach ($milestones as $milestone) {
        $date = !empty($milestone['date_prevue']) ? strtotime($milestone['date_prevue']) : false;
        $rows[] = ['Jalon : '.($date === false ? 'date à préciser' : date('d/m/Y', $date)), $value($milestone['nom'] ?? '')];
    }
    $pdf->table(['Rubrique / échéance', 'Élément attendu'], [181, 565], $rows);
    $pdf->section(($proposal ? '5.' : '4.').' Relevé de revue', 210);
    $pdf->notes('Conclusion proposée / réserves', 2);
    $pdf->table(['Action / décision', 'Responsable', 'Échéance'], [450, 160, 136], array_fill(0, 3, ['', '', '']));
    return $pdf->finish();
}
