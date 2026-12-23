/**
 * =====================================================================
 * ROLE PERMISSIONS MATRIX: assets/js/permissions.js
 * =====================================================================
 * Module 2.8.4. Client-side interactivity for the permissions matrix:
 * collapsible groups, live search filter, and the sticky save bar that
 * appears only when changes are made.
 *
 * All checkboxes track their initial state via data-initial; matrix
 * cells also track the default state via data-default so we can show
 * an "differs from default" indicator. When the user makes a change,
 * the save bar unhides itself, showing how many changes exist. Discard
 * resets all checkboxes to their initial state. The beforeunload guard
 * prevents accidental navigation before saving.
 * =====================================================================
 */

function initPermissionsMatrix() {
    const table = document.querySelector('.perm-table');
    if (!table) return;

    const form = table.closest('form');
    const savebar = document.querySelector('[data-perm-savebar]');
    const savebarCount = document.querySelector('[data-perm-savebar-count]');
    let isDirty = false;
    let formSubmitting = false;

    function allTrackedCheckboxes() {
        return Array.prototype.slice.call(
            document.querySelectorAll('.perm-table input[type=checkbox][data-initial], .perm-flag-grid input[type=checkbox][data-initial]')
        );
    }

    const roleTabs = Array.prototype.slice.call(document.querySelectorAll('.perm-role-tab'));
    const matrixWrap = document.querySelector('.perm-matrix-wrap');
    roleTabs.forEach(tab => {
        tab.addEventListener('click', () => {
            matrixWrap.dataset.roleView = tab.dataset.roleIndex;
            roleTabs.forEach(t => t.setAttribute('aria-pressed', t === tab ? 'true' : 'false'));
        });
    });

    function collectState() {
        const dirtyRoles = {};
        let dirtyCount = 0;
        allTrackedCheckboxes().forEach(cb => {
            const switchEl = cb.closest('.switch');
            const dirty = String(cb.checked ? 1 : 0) !== cb.dataset.initial;
            if (dirty) dirtyCount++;
            switchEl.classList.toggle('switch--dirty', dirty);
            if (cb.dataset.default !== undefined) {
                switchEl.classList.toggle('switch--custom', String(cb.checked ? 1 : 0) !== cb.dataset.default);
            }
            const flagCard = cb.closest('.perm-flag-card');
            if (flagCard) flagCard.classList.toggle('is-on', cb.checked);
            const cell = cb.closest('td[data-role-index]');
            if (dirty && cell) dirtyRoles[cell.dataset.roleIndex] = true;
        });

        roleTabs.forEach(tab => tab.classList.toggle('perm-role-tab--dirty', !!dirtyRoles[tab.dataset.roleIndex]));

        isDirty = dirtyCount > 0;
        if (savebar) savebar.hidden = !isDirty;
        if (savebarCount) savebarCount.textContent = dirtyCount + (dirtyCount === 1 ? ' unsaved change' : ' unsaved changes');
    }

    document.addEventListener('change', e => {
        if (!e.target.matches('.perm-table input[type=checkbox], .perm-flag-grid input[type=checkbox]')) return;
        collectState();
    });

    const discardBtn = document.querySelector('[data-perm-discard]');
    if (discardBtn) {
        discardBtn.addEventListener('click', () => {
            allTrackedCheckboxes().forEach(cb => {
                cb.checked = cb.dataset.initial === '1';
            });
            collectState();
        });
    }

    if (form) {
        form.addEventListener('submit', () => { formSubmitting = true; });
    }

    window.addEventListener('beforeunload', e => {
        if (!isDirty || formSubmitting) return;
        e.preventDefault();
        e.returnValue = '';
    });

    table.querySelectorAll('.perm-group-toggle').forEach(btn => {
        const key = 'permgroup:' + btn.dataset.group;
        let stored = null;
        try { stored = localStorage.getItem(key); } catch (e) {}
        const expanded = stored !== 'closed';
        setGroupExpanded(btn, expanded);

        btn.addEventListener('click', () => {
            const nowExpanded = btn.getAttribute('aria-expanded') !== 'true';
            setGroupExpanded(btn, nowExpanded);
            try { localStorage.setItem(key, nowExpanded ? 'open' : 'closed'); } catch (e) {}
        });
    });

    // Only the click handler and the initial/filter-cleared restore call this 
    // while a filter query is active, row visibility is driven entirely by the
    // filter's own per-row matches (see below), not by expand/collapse state.
    function setGroupExpanded(btn, expanded) {
        btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        const row = btn.closest('tr');
        let sib = row.nextElementSibling;
        while (sib && !sib.classList.contains('group-row') && !sib.classList.contains('perm-empty')) {
            sib.hidden = !expanded;
            sib = sib.nextElementSibling;
        }
    }

    const filterInput = document.getElementById('permFilter');
    const emptyRow = table.querySelector('.perm-empty');
    if (filterInput) {
        filterInput.addEventListener('keydown', e => {
            if (e.key === 'Enter') e.preventDefault();
        });
        filterInput.addEventListener('input', () => {
            const q = filterInput.value.trim().toLowerCase();
            let visibleCount = 0;

            if (!q) {
                table.querySelectorAll('.group-row').forEach(row => { row.hidden = false; });
                table.querySelectorAll('.perm-group-toggle').forEach(btn => {
                    let stored = null;
                    try { stored = localStorage.getItem('permgroup:' + btn.dataset.group); } catch (e) {}
                    setGroupExpanded(btn, stored !== 'closed');
                });
                if (emptyRow) emptyRow.hidden = true;
                return;
            }

            // While filtering, a matching group is forced open (chevron only 
            // row visibility below is driven per-row by the search match, not
            // by setGroupExpanded, so a partial match doesn't reveal siblings
            // that don't match).
            const groupHasMatch = {};
            const moduleHasMatch = {};
            table.querySelectorAll('.perm-action-row').forEach(row => {
                const matches = row.dataset.search.indexOf(q) !== -1;
                row.hidden = !matches;
                if (matches) {
                    visibleCount++;
                    groupHasMatch[row.dataset.group] = true;
                    moduleHasMatch[row.dataset.module] = true;
                }
            });

            table.querySelectorAll('.module-row').forEach(row => {
                row.hidden = !moduleHasMatch[row.dataset.module];
            });

            table.querySelectorAll('.perm-group-toggle').forEach(btn => {
                const hasMatch = !!groupHasMatch[btn.dataset.group];
                const row = btn.closest('tr');
                row.hidden = !hasMatch;
                btn.setAttribute('aria-expanded', hasMatch ? 'true' : 'false');
            });

            if (emptyRow) emptyRow.hidden = visibleCount !== 0;
        });
    }

    collectState();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPermissionsMatrix);
} else {
    initPermissionsMatrix();
}
