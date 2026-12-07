<?php if (!empty($cahier_id)): ?>
<div class="mt-2" role="group" aria-label="Comparer les PDF de réunion">
  <strong class="text-sm">Comparer les PDF :</strong>
  <?php foreach (['actuel' => 'Format actuel', 'tableaux' => 'Format tableaux'] as $previewFormat => $previewLabel): ?>
  <a class="btn btn-secondary btn-sm" target="_blank" rel="noopener"
     data-meeting-pdf="<?=e($previewFormat)?>"
     href="<?=e(url('cdc_meeting_preview.php?projet_id='.$id.'&step='.$currentStep.'&format='.$previewFormat))?>"><?=e($previewLabel)?></a>
  <?php endforeach; ?>
  <small class="text-muted">Données enregistrées, sans lancer de validation.</small>
</div>
<?php endif; ?>
