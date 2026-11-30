export default (initial = {}, expanded = true) => ({
    values: {...initial},
    isFalse(value) { return value === false || value === 0 || value === '0'; },
    isTrue(value) { return value === true || value === 1 || value === '1'; },
    criterionAllowed(value) {
        return !expanded || this.values.honors_predicate !== 'summa_cumlaude' || ['journal', 'conference'].includes(value);
    },
    resetCriterion() {
        if (this.values.honors_predicate === 'none' || !this.criterionAllowed(this.values.predicate_criteria)) {
            this.values.predicate_criteria = '';
        }
    },
    visible(field) {
        const v = this.values;
        if (field === 'title_update_status') return this.isFalse(v.title_accurate);
        if (field === 'title_update_date') return this.isFalse(v.title_accurate) && v.title_update_status === 'not_processed_laa';
        if (field === 'pdm_submission_date' || field === 'pdm_submission_proof') return this.isFalse(v.diploma_biodata_accurate);
        const honors = Boolean(v.honors_predicate) && v.honors_predicate !== 'none';
        if (field === 'predicate_criteria' || field === 'scholar_url') return honors;
        if (field === 'is_published') return honors && ['journal','conference'].includes(v.predicate_criteria);
        let group = null;
        if (field.startsWith('hki_') || field === 'partner_name') group = 'hki';
        if (field.startsWith('competition_')) group = 'lomba';
        if (field.startsWith('journal_')) group = 'journal';
        if (field.startsWith('conference_')) group = 'conference';
        if (group) {
            if (!honors || v.predicate_criteria !== group) return false;
            if (field.endsWith('completion_statement')) return this.isFalse(v.is_published);
            if (field === 'journal_published_article') return this.isTrue(v.is_published);
            if (field === 'conference_presentation_evidence') return this.isTrue(v.is_published);
        }
        return true;
    },
    documentVisible(type, waiver) {
        if (type === 'language_waiver') return waiver;
        if (expanded && type === 'diploma_biodata_statement') return this.isTrue(this.values.diploma_biodata_accurate);
        return this.visible(type);
    },
});
