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
 * Client side column sorting for the preconfigured tool tables.
 *
 * @module     core_ltix/tool_table_sort
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const Selectors = {
    table: '[data-region="ltix-tool-types"] table[data-sortable]',
    sortableHeader: 'th[data-sortkey]',
};

/**
 * Get the value a cell should be sorted by.
 *
 * @param {HTMLTableRowElement} row
 * @param {number} index Column index
 * @returns {string|number}
 */
const getSortValue = (row, index) => {
    const cell = row.cells[index];
    const raw = cell.dataset.sortvalue ?? cell.textContent.trim();
    const number = Number(raw);
    return raw !== '' && !isNaN(number) ? number : raw.toLowerCase();
};

/**
 * Sort a table by a column.
 *
 * @param {HTMLTableElement} table
 * @param {HTMLTableCellElement} header The header cell to sort by
 * @param {string} direction Either 'asc' or 'desc'
 */
const sortTable = (table, header, direction) => {
    const tbody = table.tBodies[0];
    const index = header.cellIndex;
    const factor = direction === 'asc' ? 1 : -1;
    const rows = Array.from(tbody.rows);

    rows.sort((a, b) => {
        const first = getSortValue(a, index);
        const second = getSortValue(b, index);
        if (first < second) {
            return -factor;
        }
        return first > second ? factor : 0;
    });
    rows.forEach((row) => tbody.appendChild(row));

    table.querySelectorAll(Selectors.sortableHeader).forEach((th) => {
        th.removeAttribute('aria-sort');
        th.querySelector('button')?.classList.remove('sorted');
    });
    header.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');
    header.querySelector('button')?.classList.add('sorted');
    table.dataset.sortedkey = header.dataset.sortkey;
    table.dataset.sorteddir = direction;
};

/**
 * Make the sortable headers of one table interactive.
 *
 * @param {HTMLTableElement} table
 */
const setupTable = (table) => {
    table.querySelectorAll(Selectors.sortableHeader).forEach((header) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-link p-0 text-reset fw-bold';
        button.textContent = header.textContent.trim();
        header.textContent = '';
        header.appendChild(button);
        button.addEventListener('click', () => {
            const sameColumn = table.dataset.sortedkey === header.dataset.sortkey;
            const direction = sameColumn && table.dataset.sorteddir === 'asc' ? 'desc' : 'asc';
            sortTable(table, header, direction);
        });
    });

    const initial = table.querySelector(
        `${Selectors.sortableHeader}[data-sortkey="${table.dataset.defaultsort}"]`
    );
    if (initial) {
        sortTable(table, initial, table.dataset.defaultdir === 'desc' ? 'desc' : 'asc');
    }
};

/**
 * Initialise sorting on every preconfigured tool table on the page.
 */
export const init = () => {
    document.querySelectorAll(Selectors.table).forEach(setupTable);
};
