document.querySelectorAll('[data-erp-report-filters]').forEach(form => {
    const period = form.elements.namedItem('relatorio_periodo');
    const classSelect = form.elements.namedItem('relatorio_turma');
    const downloads = form.querySelectorAll('[data-erp-report-download]');
    const statusCount = form.querySelector('[data-erp-report-status-count]');
    const fields = Array.from(form.querySelectorAll('input[name="relatorio_campos[]"]'));
    const fieldCount = form.querySelector('[data-erp-report-field-count]');
    const clearanceFilters = ['relatorio_ano', 'quitacao_aluno', 'quitacao_periodo'];
    form.elements.namedItem('contratos_periodo')?.addEventListener('change', () => {
        form.elements.namedItem('contratos_turma').value = 'todas';
        form.requestSubmit();
    });
    form.addEventListener('change', () => {
        downloads.forEach(download => { download.hidden = true; });
        const excelStatus = form.querySelector('[data-erp-excel-status]');
        if (excelStatus) excelStatus.textContent = '';
        if (statusCount) {
            const selected = form.querySelectorAll('input[name="relatorio_situacao[]"]:checked').length;
            statusCount.textContent = selected ? selected + ' selecionada(s)' : 'Todas';
        }
        if (fieldCount) fieldCount.textContent = fields.filter(field => field.checked).length + ' selecionado(s)';
    });
    const fieldActions = form.querySelector('.erp-report-field-actions');
    if (fieldActions) {
        fieldActions.hidden = false;
        fieldActions.querySelectorAll('button').forEach(button => button.addEventListener('click', () => {
            fields.forEach(field => { field.checked = button.dataset.erpRosterFields === 'all' || field.hasAttribute('data-erp-roster-student'); });
            form.dispatchEvent(new Event('change'));
        }));
    }
    period?.addEventListener('change', () => {
        if (classSelect.value !== 'todas') classSelect.value = '';
        form.requestSubmit();
    });
    clearanceFilters.forEach(name => {
        form.elements.namedItem(name)?.addEventListener('change', () => {
            form.elements.namedItem('relatorio_responsavel').value = '';
            form.requestSubmit();
        });
    });
});
