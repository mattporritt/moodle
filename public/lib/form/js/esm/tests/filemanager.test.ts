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
 * Tests for the core_form/filemanager ESM module.
 *
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {init} from '@moodle/lms/core_form/filemanager';

const clientId = 'fm1';

const listResponse = {
    list: [
        {type: 'file', fullname: 'a.txt', filename: 'a.txt', filepath: '/', icon: 'a.png', size: '1 KB'},
        {type: 'folder', fullname: 'docs', filepath: '/docs/', icon: 'f.png', children: []},
    ],
    path: [{name: 'Files', path: '/'}],
    filecount: 2,
    filepath: '/',
};

/**
 * Build the minimal server-rendered markup and init data the module expects.
 */
const renderFixture = (): void => {
    const options = {
        // eslint-disable-next-line @typescript-eslint/naming-convention
        client_id: clientId,
        itemid: 123,
        maxfiles: -1,
        maxbytes: -1,
        subdirs: true,
        userprefs: {},
        filepicker: {},
        templates: {
            iconfilename: '<div class="fp-file"><div class="fp-thumbnail"></div><div class="fp-filename"></div></div>',
            listfilename: '<div><a href="#"><span class="fp-icon"></span><span class="fp-filename"></span></a></div>',
        },
        strings: {name: 'Name', selectallornone: 'Select all/none'},
    };

    document.body.innerHTML = `
        <div id="filemanager-${clientId}" class="fm-loading">
            <div class="fp-viewbar">
                <a href="#" class="fp-vb-icons checked"></a>
                <a href="#" class="fp-vb-details"></a>
            </div>
            <div class="fp-content"></div>
        </div>
        <script type="application/json" id="filemanager-${clientId}-initdata">${JSON.stringify(options)}</script>
    `;
};

/**
 * Let the pending fetch and render promises settle.
 */
const settle = async(): Promise<void> => {
    await new Promise(resolve => {
        setTimeout(resolve, 0);
    });
};

describe('core_form/filemanager', () => {
    const notification = {
        addNotification: jest.fn(),
        exception: jest.fn(),
        alert: jest.fn(),
        saveCancelPromise: jest.fn(),
    };
    const userRepository = {setUserPreference: jest.fn()};
    let fetchMock: jest.Mock;

    beforeEach(() => {
        mockAmdModule('core/modal', {create: jest.fn()});
        mockAmdModule('core/modal_events', {shown: 'modal:shown'});
        mockAmdModule('core/notification', notification);
        mockAmdModule('core_form/changechecker', {markFormChangedFromNode: jest.fn()});
        mockAmdModule('core_form/events', {
            notifyUploadStarted: jest.fn(),
            notifyUploadCompleted: jest.fn(),
            notifyUploadChanged: jest.fn(),
        });
        mockAmdModule('core_user/repository', userRepository);

        // The legacy YUI loader is only used to bridge to the file picker and drag-and-drop helpers.
        (globalThis as unknown as {YUI: jest.Mock}).YUI = jest.fn(() => ({use: jest.fn()}));

        fetchMock = jest.fn(async() => ({text: async() => JSON.stringify(listResponse)}));
        globalThis.fetch = fetchMock as unknown as typeof fetch;

        renderFixture();
    });

    it('does nothing when the file manager markup is missing', async() => {
        document.body.innerHTML = '';

        await init('missing');

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('requests the file list and renders it in the icon view', async() => {
        await init(clientId);
        await settle();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        const [url, requestInit] = fetchMock.mock.calls[0] as [string, {body: string}];
        expect(url).toContain('/repository/draftfiles_ajax.php?action=list');
        const body = new URLSearchParams(requestInit.body);
        expect(body.get('sesskey')).toBe('test-sesskey');
        expect(body.get('client_id')).toBe(clientId);
        expect(body.get('itemid')).toBe('123');

        const root = document.querySelector(`#filemanager-${clientId}`)!;
        expect(root).toHaveClass('fm-loaded');
        expect(root).not.toHaveClass('fm-loading');
        expect(root.querySelectorAll('.fp-iconview .fp-file')).toHaveLength(2);
        expect(root.querySelector('.fp-iconview .fp-filename')).toHaveTextContent('a.txt');
    });

    it('switches to the table view, exposing the active view via aria-pressed', async() => {
        await init(clientId);
        await settle();

        const icons = document.querySelector('.fp-vb-icons')!;
        const details = document.querySelector<HTMLElement>('.fp-vb-details')!;
        expect(icons).toHaveAttribute('aria-pressed', 'true');
        expect(details).toHaveAttribute('aria-pressed', 'false');

        details.click();

        expect(details).toHaveAttribute('aria-pressed', 'true');
        expect(icons).toHaveAttribute('aria-pressed', 'false');
        const rows = document.querySelectorAll('.fp-tableview tbody tr');
        expect(rows).toHaveLength(2);
        // Folders always sort first.
        expect(rows[0]).toHaveTextContent('docs');
        expect(userRepository.setUserPreference).toHaveBeenCalledWith('filemanager_recentviewmode', 3);
    });

    it('reports a failed request once through core/notification', async() => {
        fetchMock.mockImplementation(async() => ({text: async() => JSON.stringify({error: 'Boom'})}));

        await init(clientId);
        await settle();

        expect(notification.exception).toHaveBeenCalledTimes(1);
        expect(notification.exception).toHaveBeenCalledWith(expect.objectContaining({message: 'Boom'}));
        expect(document.querySelector('.fp-iconview')).toBeNull();
    });
});
