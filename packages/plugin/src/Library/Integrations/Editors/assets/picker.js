(() => {
  let nextPickerId = 0;
  const label = (key, fallback) => window.FreeformEditorSettings?.labels?.[key] ?? fallback;
  window.FreeformEditor = {
    name(id) {
      const option = window.FreeformEditorForms?.find((item) => item.value === `freeform:${id}`);
      return option?.label || label('unavailable', 'Unavailable form');
    },
    label(id) {
      return `${label('title', 'Freeform Form')}: ${this.name(id)}`;
    },
    preview(id, domDocument = document) {
      const preview = domDocument.createElement('div');
      preview.className = 'freeform-editor-preview';
      preview.setAttribute('aria-hidden', 'true');
      const heading = domDocument.createElement('div');
      heading.className = 'freeform-editor-preview-heading';
      const icon = domDocument.createElement('span');
      icon.className = 'freeform-editor-preview-icon';
      icon.innerHTML = window.FreeformEditorSettings?.icon || '';
      const title = domDocument.createElement('span');
      title.className = 'freeform-editor-preview-title';
      title.textContent = this.name(id);
      heading.append(icon, title);
      const fields = domDocument.createElement('div');
      fields.className = 'freeform-editor-preview-fields';
      for (let index = 0; index < 3; index++) {
        const field = domDocument.createElement('div');
        field.className = 'freeform-editor-preview-field';
        const label = domDocument.createElement('span');
        label.className = 'freeform-editor-preview-label';
        const input = domDocument.createElement('span');
        input.className = 'freeform-editor-preview-input';
        field.append(label, input);
        fields.append(field);
      }
      const button = domDocument.createElement('span');
      button.className = 'freeform-editor-preview-button';
      preview.append(heading, fields, button);
      return preview;
    },
    pick(currentId = null, integration = null) {
      if (integration && window.FreeformEditorSettings?.enabled?.[integration] === false) return Promise.resolve(null);
      return new Promise((resolve) => {
        const id = 'freeform-picker-' + ++nextPickerId;
        const dialog = document.createElement('dialog');
        dialog.className = 'freeform-editor-picker';
        dialog.innerHTML = [
          '<form method="dialog">',
          '<h2></h2>',
          '<label></label>',
          '<div class="select"><select autofocus></select></div>',
          '<footer><button type="button" class="btn"></button><button type="submit" class="btn submit"></button></footer>',
          '</form>',
        ].join('');

        const title = dialog.querySelector('h2');
        const prompt = dialog.querySelector('label');
        const select = dialog.querySelector('select');
        const cancel = dialog.querySelector('button[type="button"]');
        const choose = dialog.querySelector('button[type="submit"]');
        title.id = id + '-title';
        title.textContent = label('title', 'Freeform Form');
        dialog.setAttribute('aria-labelledby', title.id);
        select.id = id;
        prompt.htmlFor = id;
        prompt.textContent = label('prompt', 'Select a form');
        cancel.textContent = label('cancel', 'Cancel');
        choose.textContent = label('select', 'Select');

        const options = window.FreeformEditorForms ?? [];
        for (const option of options) {
          select.add(new Option(option.label, option.value));
        }
        const current = currentId ? 'freeform:' + currentId : '';
        if (current && !options.some((option) => option.value === current)) {
          select.add(new Option(label('unavailable', 'Unavailable form'), current));
        }
        select.value = current;

        const sync = () => { choose.disabled = !/^freeform:[1-9][0-9]*$/.test(select.value); };
        let result = null;
        select.addEventListener('change', sync);
        cancel.addEventListener('click', () => dialog.close());
        dialog.querySelector('form').addEventListener('submit', (event) => {
          event.preventDefault();
          if (!choose.disabled) {
            result = { id: Number(select.value.slice(9)), label: select.selectedOptions[0].text };
            dialog.close();
          }
        });
        dialog.addEventListener('close', () => {
          dialog.remove();
          resolve(result);
        }, { once: true });

        sync();
        document.body.append(dialog);
        dialog.showModal();
      });
    },
  };
})();
