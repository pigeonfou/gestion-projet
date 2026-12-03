<?php
require_once __DIR__.'/cdc_pdf.php';
require_once __DIR__.'/meeting_pdf.php';

function cdcMeetingNumber($value, int $decimals = 2): string {
    return number_format(estimationDecimal($value), $decimals, ',', ' ');
}

function cdcMeetingEstimate(array $st): array {
    $costly = stTypeHasCost((string)($st['type'] ?? 'Matériel'));
    $quantity = estimationDecimal($st['quantite'] ?? 1, 1);
    $unit = $st['cout_unitaire'] ?? $st['cout_estime'] ?? null;
    $unknown = $costly && (!empty($st['cout_unitaire_inconnu']) || $unit === null || $unit === '' || estimateIsUnknown($unit));
    $delay = $st['delai_jours'] ?? null;
    $delayUnknown = !empty($st['delai_inconnu']) || $delay === null || $delay === '' || estimateIsUnknown($delay);
    return [
        'costly' => $costly, 'quantity' => $quantity,
        'unit' => $unknown ? null : estimationDecimal($unit),
        'total' => $unknown ? null : $quantity * estimationDecimal($unit),
        'tax' => ($st['cout_taxe'] ?? 'HT') === 'TTC' ? 'TTC' : 'HT',
        'delay' => $delayUnknown ? 'À préciser' : cdcMeetingNumber($delay, 0).' jours',
    ];
}

function cdcMeetingSolution(CdcMeetingPdf $pdf, array $st, array $byUid): void {
    $id = (string)($st['id'] ?? 'S.T.');
    $type = (string)($st['type'] ?? 'Matériel');
    $pdf->field($id.' - '.$type, (string)($st['description'] ?? ''));
    foreach (['parent_uid' => 'Sous-élément de', 'reference_uid' => 'Référence technique liée'] as $key => $label) {
        if (!empty($st[$key])) {
            $linked = $byUid[$st[$key]] ?? null;
            $pdf->paragraph($label.' '.($linked ? ($linked['id']??'S.T.').' - '.($linked['description']??'') : 'une S.T. non disponible'), 9);
        }
    }
    $estimate = cdcMeetingEstimate($st);
    if ($estimate['costly']) {
        $pdf->metrics([
            'Quantité' => rtrim(rtrim(cdcMeetingNumber($estimate['quantity'], 6), '0'), ','),
            'Coût unitaire '.$estimate['tax'] => $estimate['unit'] === null ? 'À préciser' : cdcMeetingNumber($estimate['unit'], 3).' €',
            'Total '.$estimate['tax'] => $estimate['total'] === null ? 'À préciser' : cdcMeetingNumber($estimate['total']).' €',
        ]);
    } else {
        $pdf->paragraph($type === 'S.T.x.x' ? 'Référence liée : coût porté par la solution référencée.' : 'Réalisation interne : sans coût direct saisi.', 9);
    }
    if ($type !== 'S.T.x.x') {
        $pdf->paragraph('Délai : '.$estimate['delay'].'   |   Risque / incertitude : '.(normalizeEstimationVariation($st['variation']??'') ?: 'À préciser'), 9);
    }
}

function cdcBuildMeetingDocument(array $specs, string $project, array $milestones, string $version): string {
    $proposal = ($specs['_validation_step'] ?? 1) === 2;
    $title = $proposal ? 'Proposition Technique' : 'Cahier des charges';
    $pdf = new CdcMeetingPdf($title, $project, substr($version, 0, 12));
    $functions = $specs['fonctions'] ?? [];
    $solutions = array_values(array_filter($specs['specs_techniques'] ?? [], static fn($st) => trim((string)($st['description']??'')) !== ''));
    $groups = [];
    foreach ($solutions as $st) $groups[(string)($st['sf']??'')][] = $st;
    $byUid = array_column($solutions, null, 'uid');
    $missing = count(array_filter($functions, static fn($sf) => empty($groups[$sf['id']??''])));
    $pdf->paragraph($project, 17, true);
    $pdf->paragraph('Support de réunion de validation technique', 11, false, '0.05 0.36 0.43');
    $pdf->paragraph('Référence de contenu : '.$version, 8, false, '0.30 0.38 0.43');
    $pdf->metrics($proposal
        ? ['Fonctions' => count($functions), 'Solutions techniques' => count($solutions), 'Fonctions sans S.T.' => $missing]
        : ['Fonctions à examiner' => count($functions), 'Document' => 'Expression du besoin']);
    $pdf->notes('Réunion - Date / participants', 1);

    $pdf->section('1. Cadre et besoin');
    foreach ([
        'objectifs' => 'Objectifs et contexte',
        'resultats_attendus' => 'Hors périmètre',
        'cas_usage' => 'Contraintes',
        'profils_utilisateurs' => 'Utilisateurs concernés',
    ] as $key => $label) $pdf->field($label, (string)($specs[$key] ?? ''));

    if ($proposal) {
        $ht = 0.0; $ttc = 0.0; $unknown = 0;
        foreach ($solutions as $st) {
            $estimate = cdcMeetingEstimate($st);
            if (!$estimate['costly']) continue;
            if ($estimate['total'] === null) { $unknown++; continue; }
            if ($estimate['tax'] === 'TTC') $ttc += $estimate['total']; else $ht += $estimate['total'];
        }
        $pdf->section('2. Synthèse de la proposition');
        $pdf->metrics([
            'Sous-total connu HT' => cdcMeetingNumber($ht).' €',
            'Sous-total connu TTC' => cdcMeetingNumber($ttc).' €',
            'Coûts restant à préciser' => $unknown,
        ]);
        $pdf->paragraph('Les bases HT et TTC sont présentées séparément. Les sous-totaux correspondent aux quantités saisies pour les S.T. Les délais et incertitudes sont détaillés avec chaque solution.', 9);
        if ($missing) $pdf->field('Points ouverts', $missing.' fonction(s) sans solution technique renseignée. Elles sont signalées dans les fiches suivantes.');
    }

    $targets = $specs['decision_cibles'] ?? [];
    if ($targets) {
        $pdf->field('Périmètre des cibles de décision', (string)($targets['perimetre']??''));
        foreach ([
            'budget' => ['Budget cible', ' € '.($targets['taxe']??'HT')],
            'quantite' => ['Quantité d’équipements', ''],
            'delai' => ['Délai cible', ' jours calendaires'],
            'charge' => ['Plafond de charge', ' jours-personnes'],
            'tva' => ['TVA de rapprochement', ' %'],
        ] as $key => [$label, $unit]) {
            if (isset($targets[$key]) && $targets[$key] !== '') $pdf->field($label, cdcMeetingNumber($targets[$key]).$unit);
        }
    }

    $pdf->section($proposal ? '3. Réponses techniques par fonction' : '2. Exigences fonctionnelles');
    foreach ($functions as $sf) {
        $id = (string)($sf['id'] ?? 'S.F.');
        $level = ($sf['indicateur'] ?? '') === 'Obligatoire' ? 'Impératif' : ($sf['indicateur'] ?? 'Niveau à préciser');
        $meta = trim((string)($sf['domaine'] ?? '')) ?: 'Domaine à préciser';
        $pdf->card($id, (string)($sf['description'] ?? ''), $meta.' / '.($level ?: 'Niveau à préciser'));
        $pdf->field('Détail / critères', (string)($sf['criteres'] ?? ''));
        $pdf->field('À préciser / notes', (string)($sf['notes'] ?? ''));
        if ($proposal) {
            if (empty($groups[$id])) {
                $pdf->paragraph('POINT OUVERT - Aucune S.T. renseignée pour cette fonction.', 10, true, '0.48 0.27 0.05');
            } else {
                foreach ($groups[$id] as $st) cdcMeetingSolution($pdf, $st, $byUid);
            }
        }
        $pdf->notes('Échanges / actions pour '.$id, 2);
    }
    if (!$functions) $pdf->paragraph('Aucune spécification fonctionnelle renseignée.');
    if ($proposal) {
        // Preserve visible legacy solutions whose functional reference is missing.
        $known = array_column($functions, 'id');
        $orphans = array_filter($solutions, static fn($st) => !in_array($st['sf']??'', $known, true));
        if ($orphans) {
            $pdf->section('Rattachements fonctionnels à préciser');
            foreach ($orphans as $st) {
                $pdf->paragraph('Fonction référencée : '.($st['sf']??'non renseignée'), 9);
                cdcMeetingSolution($pdf, $st, $byUid);
            }
        }
    }

    $pdf->section(($proposal ? '4.' : '3.').' Planning et livrables');
    $pdf->field('Délais de livraison et de mise en service', (string)($specs['delais']??''));
    $pdf->field('Livrables attendus', (string)($specs['livrables_attendus']??''));
    if (!$milestones) $pdf->paragraph('Aucun jalon renseigné.');
    foreach ($milestones as $milestone) {
        $date = !empty($milestone['date_prevue']) ? date('d/m/Y', strtotime($milestone['date_prevue'])) : 'Date à préciser';
        $pdf->field('Jalon - '.$date, (string)($milestone['nom']??''));
    }

    $pdf->section(($proposal ? '5.' : '4.').' Relevé de revue', 300);
    $pdf->paragraph('À compléter pendant la réunion. Reporter ensuite les conclusions et actions dans OddWorks.', 9);
    $pdf->notes('Conclusion proposée / réserves', 3);
    $pdf->notes('Actions - Responsable / échéance', 4);
    return $pdf->finish();
}
