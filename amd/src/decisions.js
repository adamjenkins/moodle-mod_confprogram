// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Decision report (decisions.php): a select-all checkbox for the row
 * checkboxes, and a confirm-before-submit gate on the bulk-apply button and on
 * each row's own "Save decision" button. This plugin's first AMD module --
 * everything else in mod_confprogram is plain server-rendered forms.
 *
 * 2026-12-05 (MoodleMoot Japan 2027): "Select all over" ticks every row whose
 * average reviewer score (the row checkbox's data-average, computed by
 * decision_report::average_grade()) reaches the passing grade typed beside it,
 * and unticks the rest -- the same rule as decision_report::ids_at_or_over().
 *
 * 2026-12-05 (follow-up 1): the bulk dialog lists every submission it will change, with
 * its current status and the new decision, then asks "Do you wish to continue?"; the
 * count uses singular and plural strings. Confirming sets the form's bulkconfirmed field,
 * without which decisions.php shows its own confirm page (the no-JavaScript path).
 *
 * 2026-07-09: the per-row and bulk confirm gates now also cover recording a
 * 'resubmit' decision specifically -- unlike accept/reject/waitlist (deferred
 * until Display phase), resubmit sends its notification IMMEDIATELY, so an
 * organiser gets an extra warning (and a chance to cancel) before that
 * irreversible send happens.
 *
 * @module     mod_confprogram/decisions
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getString, getStrings} from 'core/str';

/**
 * Toggles every row checkbox to match the header "select all" checkbox.
 *
 * @param {HTMLElement} root The decisions form element
 */
const wireSelectAll = (root) => {
    const selectAll = root.querySelector('.mod_confprogram-select-all');
    if (!selectAll) {
        return;
    }

    selectAll.addEventListener('change', () => {
        root.querySelectorAll('.mod_confprogram-row-checkbox').forEach((checkbox) => {
            checkbox.checked = selectAll.checked;
        });
    });
};

/**
 * "Select all over <grade>": ticks the rows whose average reviewer score is at or above
 * the passing grade and unticks every other row. Rows without a graded review have no
 * data-average and are never ticked. An empty or non-numeric grade does nothing.
 *
 * @param {HTMLElement} root The decisions form element
 */
const wireSelectOver = (root) => {
    const button = root.querySelector('.mod_confprogram-select-over');
    const input = root.querySelector('.mod_confprogram-passinggrade');
    if (!button || !input) {
        return;
    }

    button.addEventListener('click', () => {
        const passing = parseFloat(input.value);
        if (input.value.trim() === '' || Number.isNaN(passing)) {
            input.focus();
            return;
        }
        root.querySelectorAll('.mod_confprogram-row-checkbox').forEach((checkbox) => {
            const average = checkbox.dataset.average === undefined ? NaN : parseFloat(checkbox.dataset.average);
            checkbox.checked = !Number.isNaN(average) && average >= passing;
        });
        const selectAll = root.querySelector('.mod_confprogram-select-all');
        if (selectAll) {
            selectAll.checked = false;
        }
    });

    // Enter in the grade box selects rather than submitting the bulk form.
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            button.click();
        }
    });
};

/**
 * Builds the bulk dialog body: the count line, a scrolling table of every checked row's
 * title, current status and new decision, and the question. Text goes in as textContent,
 * never as HTML, so a title cannot inject markup.
 *
 * @param {string} intro The count line (or the Resubmit warning)
 * @param {NodeListOf<HTMLInputElement>} checked The checked row checkboxes
 * @param {string} decisionLabel The new decision's name
 * @param {Object} strings Preloaded strings
 * @return {string} HTML
 */
const buildBulkMessage = (intro, checked, decisionLabel, strings) => {
    const wrapper = document.createElement('div');
    const introLine = document.createElement('p');
    introLine.textContent = intro;
    wrapper.appendChild(introLine);

    const box = document.createElement('div');
    box.className = 'mod_confprogram-bulk-list mb-3';
    box.setAttribute('tabindex', '0');
    const table = document.createElement('table');
    table.className = 'generaltable mb-0';
    const head = table.createTHead().insertRow();
    [strings.title, strings.bulkcurrentstatus, strings.bulknewdecision].forEach((label) => {
        const th = document.createElement('th');
        th.setAttribute('scope', 'col');
        th.textContent = label;
        head.appendChild(th);
    });
    const body = table.createTBody();
    checked.forEach((checkbox) => {
        const row = body.insertRow();
        [checkbox.dataset.title || '', checkbox.dataset.status || '', decisionLabel].forEach((text) => {
            row.insertCell().textContent = text;
        });
    });
    box.appendChild(table);
    wrapper.appendChild(box);

    const question = document.createElement('p');
    question.className = 'fw-bold mb-0';
    question.textContent = strings.bulkcontinue;
    wrapper.appendChild(question);

    return wrapper.innerHTML;
};

/**
 * Gates the bulk-apply button behind a confirm dialog naming the chosen
 * decision and listing every submission it will touch. A synthetic second click
 * (not form.submit(), so the button's own name=applybulkdecision/value=1
 * pair is still included in the POST body) re-enters this same listener and
 * lets the real submission through once confirmed.
 *
 * @param {HTMLElement} root The decisions form element
 * @param {Object} strings Preloaded strings (see init())
 */
const wireBulkApply = (root, strings) => {
    const applyButton = root.querySelector('.mod_confprogram-apply-bulk-decision');
    if (!applyButton) {
        return;
    }

    applyButton.addEventListener('click', (event) => {
        if (applyButton.dataset.confirmed === '1') {
            applyButton.dataset.confirmed = '';
            return;
        }

        event.preventDefault();

        const decisionSelect = root.querySelector('[name=bulkdecision]');
        const checked = root.querySelectorAll('.mod_confprogram-row-checkbox:checked');

        if (!decisionSelect || !decisionSelect.value || checked.length === 0) {
            return;
        }

        const decisionLabel = decisionSelect.options[decisionSelect.selectedIndex].text;

        // Resubmit sends its notification immediately (unlike accept/reject/
        // waitlist, which stay deferred until Display phase) -- a distinct,
        // stronger warning naming just the count, not the decision label (the
        // string already says "Resubmit").
        const suffix = checked.length === 1 ? 'one' : '';
        const confirmpromise = decisionSelect.value === 'resubmit'
            ? getString('confirmbulkdecisionresubmit' + suffix, 'mod_confprogram', checked.length)
            : getString('confirmbulkdecision' + suffix, 'mod_confprogram', {decision: decisionLabel, count: checked.length});

        confirmpromise.then((intro) => {
            Notification.confirm(
                strings.applybulkdecision,
                buildBulkMessage(intro, checked, decisionLabel, strings),
                strings.applybulkdecision,
                strings.cancel,
                () => {
                    const confirmedField = root.querySelector('.mod_confprogram-bulk-confirmed');
                    if (confirmedField) {
                        confirmedField.value = '1';
                    }
                    applyButton.dataset.confirmed = '1';
                    applyButton.click();
                }
            );
            return null;
        }).catch(Notification.exception);
    });
};

/**
 * Gates each row's own "Save decision" button behind a confirm dialog when
 * (and only when) that row's selected decision is 'resubmit' -- accept/reject/
 * waitlist keep their existing no-confirm behaviour, since only resubmit has an
 * immediate, irreversible-once-sent side effect (see this module's docblock).
 *
 * @param {HTMLElement} root The decisions form element
 * @param {Object} strings Preloaded {savedecision, cancel, confirmresubmitdecision} strings
 */
const wireRowDecisions = (root, strings) => {
    root.querySelectorAll('button[name="decidesubmissionid"]').forEach((button) => {
        button.addEventListener('click', (event) => {
            if (button.dataset.confirmed === '1') {
                button.dataset.confirmed = '';
                return;
            }

            const row = button.closest('tr');
            const select = row ? row.querySelector(`select[name="decision_${button.value}"]`) : null;
            if (!select || select.value !== 'resubmit') {
                return;
            }

            event.preventDefault();

            Notification.confirm(
                strings.savedecision,
                strings.confirmresubmitdecision,
                strings.savedecision,
                strings.cancel,
                () => {
                    button.dataset.confirmed = '1';
                    button.click();
                }
            );
        });
    });
};

/**
 * Initialises the Decision report's select-all checkbox, bulk-apply confirm
 * dialog, and per-row resubmit confirm dialog. Called from decisions.php.
 *
 * @return {Promise}
 */
export const init = async() => {
    const root = document.getElementById('mod_confprogram-decisions-form');
    if (!root) {
        return;
    }

    const [
        applybulkdecision, savedecision, confirmresubmitdecision, cancel,
        title, bulkcurrentstatus, bulknewdecision, bulkcontinue,
    ] = await getStrings([
        {key: 'applybulkdecision', component: 'mod_confprogram'},
        {key: 'savedecision', component: 'mod_confprogram'},
        {key: 'confirmresubmitdecision', component: 'mod_confprogram'},
        {key: 'cancel', component: 'core'},
        {key: 'title', component: 'mod_confsubmissions'},
        {key: 'bulkcurrentstatus', component: 'mod_confprogram'},
        {key: 'bulknewdecision', component: 'mod_confprogram'},
        {key: 'bulkcontinue', component: 'mod_confprogram'},
    ]);

    wireSelectAll(root);
    wireSelectOver(root);
    wireBulkApply(root, {applybulkdecision, cancel, title, bulkcurrentstatus, bulknewdecision, bulkcontinue});
    wireRowDecisions(root, {savedecision, confirmresubmitdecision, cancel});
};
