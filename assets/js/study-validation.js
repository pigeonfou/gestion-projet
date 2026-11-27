(() => {
  const dialog = document.getElementById('studyValidation');
  const frame = dialog.querySelector('iframe');
  document.querySelectorAll('[data-study-validation]').forEach(button => button.addEventListener('click', () => {
    const save = document.querySelector('[type=submit][form=formSpecsTech]');
    if (save && !save.hidden) {
      window.alert('Enregistrez les modifications avant de préparer ou importer une validation.');
      return;
    }
    const url = new URL(frame.dataset.validationUrl, location.href);
    url.searchParams.set('mode', button.dataset.studyValidation);
    frame.src = url.href;
    dialog.showModal();
  }));
  dialog.querySelector('[data-close-study]').addEventListener('click', () => dialog.close());
  window.addEventListener('message', event => {
    if (event.origin === location.origin && event.source === frame.contentWindow && event.data?.type === 'cdc-response-imported') location.reload();
  });
})();
