/**
 * COmanage Registry Reorder JavaScript
 *
 * Portions licensed to the University Corporation for Advanced Internet
 * Development, Inc. ("UCAID") under one or more contributor license agreements.
 * See the NOTICE file distributed with this work for additional information
 * regarding copyright ownership.
 *
 * UCAID licenses this file to you under the Apache License, Version 2.0
 * (the "License"); you may not use this file except in compliance with the
 * License. You may obtain a copy of the License at:
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

// Drag-and-drop and move up/down reordering for index tables.
// Requires SortableJS and the global csrfToken.
(function() {
  'use strict';

  // Set while a drag is in progress (and briefly after), so the pointer release
  // that ends a drag is never treated as a row click
  let suppressRelease = false;

  async function saveOrder(tbody, ids) {
    // Gather the data attributes from the tbody element
    const { reorderUrl, reorderModel, reorderParentAttr, reorderParentId, reorderError } = tbody.dataset;
    // Build the POST (note that the post will only include the parent foreign key + id if it exists)
    const resp = await fetch(reorderUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify({
        [reorderModel]: ids.map(id => (
          reorderParentAttr
            ? { id: Number(id), [reorderParentAttr]: Number(reorderParentId) }
            : { id: Number(id) }
        )),
      }),
    });

    if(!resp.ok) {
      const body = await resp.json().catch(() => ({}));
      // Use the server's error message if the response is JSON, otherwise use the generic message
      throw new Error(body.message || `${reorderError} (${resp.status})`);
    }
  }

  function reportError(message) {
    // For this purpose, the alert() message will be 
    // more effective than a flash() message.
    window.alert(message);
  }

  // Update the displayed Order column to match the current row order.
  // This allows us to show the change without doing a page reload.
  function renumberOrdrCells(tbody) {
    tbody.querySelectorAll('tr[data-id]').forEach((tr, i) => {
      const cell = tr.querySelector('.ordr-cell .field-value');
      if(cell) {
        cell.textContent = i + 1;
      } 
    });
  }

  // Explicitly close the action menu containing the given element
  function closeMenu(el) {
    const toggle = el.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]');
    if(toggle && window.bootstrap) {
      bootstrap.Dropdown.getInstance(toggle)?.hide();
    }
  }

  function initTable(tbody) {
    let previousOrder = [];
    let saving = false;

    // Using the sortable library:
    const sortable = Sortable.create(tbody, {
      handle: '.reorder-handle',
      draggable: 'tr[data-id]',
      dataIdAttr: 'data-id',
      animation: 150,
      onStart() {
        previousOrder = sortable.toArray();
        suppressRelease = true;
      },
      onEnd(e) {
        // The mouseup/click that follows a drag release fires after this;
        // clear the flag once it's had a chance to be swallowed
        setTimeout(() => { suppressRelease = false; }, 0);

        if(e.oldIndex === e.newIndex) return;
        commit(sortable.toArray(), () => sortable.sort(previousOrder, true), [e.item]);
      },
    });

    async function commit(ids, revert = null, rows = []) {
      if(saving) {
        return;
      }
      saving = true;
      sortable.option('disabled', true);
      rows.forEach(tr => tr.classList.add('reorder-saving'));
      tbody.setAttribute('aria-busy', 'true');

      try {
        await saveOrder(tbody, ids);
        // Apply the saved order
        sortable.sort(ids, true);
        renumberOrdrCells(tbody);
      } catch (err) {
        if(revert) {
          revert();
        }
        reportError(err.message);
      } finally {
        rows.forEach(tr => tr.classList.remove('reorder-saving'));
        sortable.option('disabled', false);
        saving = false;
      }
    }

    // Row navigation (comanage.js) happens on mouseup, so the handle must never
    // let a mouseup reach the row.
    tbody.addEventListener('mouseup', (e) => {
      if(e.target.closest('.reorder-handle')) {
        e.stopPropagation();
      }
    }, true);

    // This runs before a click handler on the row itself
    tbody.addEventListener('click', (e) => {
      if(e.target.closest('.reorder-handle')) {
        // The handle is only for dragging - don't let it trigger the row link
        e.preventDefault();
        e.stopPropagation();
        return;
      }

      const link = e.target.closest('.reorder-move');
      if(!link) {
        return;
      }

      e.preventDefault();
      e.stopPropagation();
      closeMenu(link);

      const row = link.closest('tr[data-id]');
      const ids = sortable.toArray();
      const from = ids.indexOf(row.dataset.id);
      const to = link.classList.contains('reorder-move-up') ? from - 1 : from + 1;

      if(from < 0 || to < 0 || to >= ids.length) {
        return;
      }

      [ids[from], ids[to]] = [ids[to], ids[from]];
      commit(ids, null, [row]);
    }, true);
  }

  document.addEventListener('DOMContentLoaded', () => {
    if(typeof Sortable === 'undefined' || typeof csrfToken === 'undefined') {
      return;
    }

    const tbodies = document.querySelectorAll('tbody[data-reorder-url][data-reorder-model]');
    if(!tbodies.length) {
      return;
    }

    // Swallow the release that ends a drag, wherever the pointer lands so as not to 
    // accidentally trigger a row click (or mouseup).
    ['mouseup', 'click'].forEach((type) => {
      document.addEventListener(type, (e) => {
        if(suppressRelease) {
          e.preventDefault();
          e.stopPropagation();
        }
      }, true);
    });

    tbodies.forEach(initTable);
  });
})();