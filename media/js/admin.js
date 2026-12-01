(() => {
  const boot = () => {
    const options = window.Joomla && Joomla.getOptions ? Joomla.getOptions('plg_content_dc_geo') : null;

    if (!options || !options.url || !options.token) {
      return;
    }

    document.querySelectorAll('.dc-geo-test').forEach((button) => {
      if (button.dataset.dcGeoBound === '1') {
        return;
      }

      button.dataset.dcGeoBound = '1';
      button.addEventListener('click', () => testConnection(button, options));
    });

    document.querySelectorAll('.dc-geo-generate').forEach((button) => {
      if (button.dataset.dcGeoBound === '1') {
        return;
      }

      button.dataset.dcGeoBound = '1';
      button.addEventListener('click', () => generate(button, options));

      const field = document.getElementById(button.dataset.target || '');

      if (field) {
        field.addEventListener('input', () => {
          const labels = options.text || {};
          const next = field.value.trim() ? labels.regenerate : labels.generate;

          if (next) {
            button.textContent = next;
          }
        });
      }
    });
  };

  const readArticle = (editorId) => {
    const editors = window.Joomla && Joomla.editors && Joomla.editors.instances;
    const editor = editors ? editors[editorId] : null;

    if (editor && typeof editor.getValue === 'function') {
      try {
        const value = editor.getValue();

        if (typeof value === 'string' && value.trim() !== '') {
          return value;
        }
      } catch (error) {
        // The editor can throw before it is ready. The textarea still holds the article.
      }
    }

    const field = document.getElementById(editorId);

    return field ? field.value : '';
  };

  const fieldValue = (id) => {
    const field = document.getElementById(id);

    return field ? field.value : '';
  };

  const renderReport = (node, report) => {
    node.replaceChildren();

    const alert = document.createElement('div');
    alert.className = 'alert ' + (report && report.ok ? 'alert-success' : 'alert-danger');

    const title = document.createElement('strong');
    title.textContent = (report && report.headline) || '';
    alert.appendChild(title);

    const rows = report && Array.isArray(report.rows) ? report.rows : [];

    if (rows.length) {
      const table = document.createElement('table');
      table.className = 'table table-sm mt-2 mb-0';

      rows.forEach((row) => {
        const tr = document.createElement('tr');
        const th = document.createElement('th');
        const td = document.createElement('td');

        th.scope = 'row';
        th.textContent = row.label || '';
        th.style.width = '16rem';
        td.textContent = row.value || '';
        td.style.whiteSpace = 'pre-wrap';
        tr.append(th, td);
        table.appendChild(tr);
      });

      alert.appendChild(table);
    }

    node.appendChild(alert);
  };

  const testConnection = async (button, options) => {
    const report = document.getElementById(button.dataset.report || '');
    const body = new FormData();
    const previous = button.textContent;

    body.append(options.token, '1');
    body.append('task', 'test');
    body.append('provider', fieldValue(button.dataset.provider || 'jform_params_provider'));
    body.append('model', fieldValue(button.dataset.model || 'jform_params_model'));
    body.append('api_key', fieldValue(button.dataset.key || 'jform_params_api_key'));

    button.disabled = true;
    button.textContent = options.text.testing || previous;

    if (report) {
      report.replaceChildren();
    }

    try {
      const response = await fetch(options.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'X-CSRF-Token': options.token,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body,
      });

      let payload = null;

      try {
        payload = await response.json();
      } catch (error) {
        payload = null;
      }

      if (!payload || payload.success === false) {
        throw new Error((payload && payload.message) || options.text.testFailed);
      }

      const row = Array.isArray(payload.data) ? payload.data[0] : payload.data;

      if (!report || !row || !Array.isArray(row.rows)) {
        throw new Error(options.text.testFailed);
      }

      renderReport(report, row);
    } catch (error) {
      if (report) {
        renderReport(report, {
          ok: false,
          headline: error && error.message ? error.message : options.text.testFailed,
          rows: [],
        });
      }
    } finally {
      button.disabled = false;
      button.textContent = options.text.test || previous;
    }
  };

  const generate = async (button, options) => {
    const labels = options.text || {};
    const target = document.getElementById(button.dataset.target || '');
    const status = document.getElementById(button.dataset.status || '');
    const article = readArticle(options.editor || 'jform_articletext');

    if (!target) {
      return;
    }

    if (!article || !article.trim()) {
      if (status) {
        status.textContent = labels.empty || '';
        status.classList.add('text-danger');
      }

      return;
    }

    const body = new FormData();
    body.append(options.token, '1');
    body.append('title', fieldValue('jform_title'));
    body.append('article', article);
    body.append('id', fieldValue('jform_id'));
    body.append('catid', fieldValue('jform_catid'));

    const previous = button.textContent;
    button.disabled = true;
    button.textContent = labels.working || button.textContent;

    if (status) {
      status.textContent = '';
      status.classList.remove('text-danger');
    }

    try {
      const response = await fetch(options.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'X-CSRF-Token': options.token,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body,
      });

      let payload = null;

      try {
        payload = await response.json();
      } catch (error) {
        payload = null;
      }

      if (!payload || payload.success === false) {
        throw new Error((payload && payload.message) || labels.failed || '');
      }

      const row = Array.isArray(payload.data) ? payload.data[0] : payload.data;
      const summary = row && typeof row.summary === 'string' ? row.summary.trim() : '';

      if (!summary) {
        throw new Error(labels.failed || '');
      }

      target.value = summary;
      target.dispatchEvent(new Event('change', { bubbles: true }));
      target.dispatchEvent(new Event('input', { bubbles: true }));
      button.textContent = labels.regenerate || previous;

      if (status) {
        status.textContent = labels.savedHint || '';
      }
    } catch (error) {
      button.textContent = previous;

      if (status) {
        status.textContent = error && error.message ? error.message : (labels.failed || '');
        status.classList.add('text-danger');
      }
    } finally {
      button.disabled = false;
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
