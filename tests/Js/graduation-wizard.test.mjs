import test from 'node:test';
import assert from 'node:assert/strict';
import wizard from '../../resources/js/graduation-wizard.js';

test('title change, PDM and honors branches show only applicable inputs',()=>{
 const w=wizard({title_accurate:'1',honors_predicate:'none',diploma_biodata_accurate:'1'});
 assert.equal(w.visible('title_update_status'),false);
 assert.equal(w.visible('predicate_criteria'),false);
 assert.equal(w.documentVisible('pdm_submission_proof',false),false);
 w.values.title_accurate='0'; w.values.title_update_status='not_processed_laa';
 assert.equal(w.visible('title_update_date'),true);
 w.values.honors_predicate='cumlaude';w.values.predicate_criteria='conference';w.values.is_published='0';
 assert.equal(w.visible('conference_name'),true);
 assert.equal(w.visible('journal_name'),false);
 assert.equal(w.documentVisible('conference_completion_statement',false),true);
 assert.equal(w.documentVisible('conference_presentation_evidence',false),false);
 w.values.is_published='1';
 assert.equal(w.documentVisible('conference_presentation_evidence',false),true);
 assert.equal(w.documentVisible('conference_completion_statement',false),false);
});
test('EPRT waiver proof is shown only when classified as waiver',()=>{
 const w=wizard({});assert.equal(w.documentVisible('language_waiver',false),false);
 assert.equal(w.documentVisible('language_waiver',true),true);
 assert.equal(w.documentVisible('approval_sheet',false),true);
});

test('S2 disappears and its selection clears when switching to Summa-Cumlaude', () => {
 const w = wizard({honors_predicate: 'cumlaude', predicate_criteria: 'journal', journal_index: 's2'});
 assert.equal(w.journalIndexAllowed('s2'), true);
 w.values.honors_predicate = 'summa_cumlaude';
 w.resetCriterion();
 assert.equal(w.journalIndexAllowed('s2'), false);
 assert.equal(w.journalIndexAllowed('s1'), true);
 assert.equal(w.values.journal_index, '');
});
