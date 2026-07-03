// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 Tests for the core_comment/comment ESM module.

 @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fetchOne} from '@moodle/lms/core/ajax';
import {init, type CommentOptions} from '@moodle/lms/core_comment/comment';

const options: CommentOptions = {
	client_id: 'abc',
	commentarea: 'page_comments',
	itemid: 0,
	courseid: 2,
	contextid: 5,
	contextlevel: 'course',
	instanceid: 2,
	component: 'block_comments',
};

const commentItem = (id: number): string => `<li id="comment-${id}-abc">Comment ${id}
    <a href="#" id="comment-delete-abc-${id}">Delete</a></li>`;

const fragment = (...ids: number[]): {html: string} => ({
	html: `<ul id="comment-list-abc" class="comment-list"><li class="first"></li>${ids.map(commentItem).join('')}</ul>`,
});

const setupDom = (): void => {
	document.body.innerHTML = `
        <div id="comment-ctrl-abc" style="display: none">
            <a href="#" id="comment-link-abc"><span id="comment-link-text-abc">Comments (<span class="comment-link-count">0</span>)</span></a>
            <div id="comment-list-container-abc"></div>
            <textarea id="dlg-content-abc"></textarea>
            <a href="#" id="comment-action-post-abc">Save</a>
            <a href="#" id="comment-action-cancel-abc">Cancel</a>
        </div>`;
};

/** Let queued promise callbacks run. */
const flush = async (): Promise<void> => {
	await new Promise(resolve => {
		setTimeout(resolve, 0);
	});
};

const click = async (id: string): Promise<void> => {
	document.getElementById(id)?.click();
	await flush();
};

describe('core_comment/comment', () => {
	beforeEach(() => {
		setupDom();
		(fetchOne as jest.Mock).mockReset();
	});

	it('does nothing when the comment area is not in the page', () => {
		document.body.replaceChildren();
		expect(() => {
			init(options);
		}).not.toThrow();
		expect(fetchOne).not.toHaveBeenCalled();
	});

	it('loads the comment list through the fragment web service when expanded', async () => {
		(fetchOne as jest.Mock).mockResolvedValue(fragment(1, 2));

		init(options);
		await click('comment-link-abc');

		expect(fetchOne).toHaveBeenCalledTimes(1);
		const request = (fetchOne as jest.Mock).mock.calls[0][0];
		expect(request.methodname).toBe('core_get_fragment');
		expect(request.args).toMatchObject({component: 'core_comment', callback: 'comment_list', contextid: 5});
		expect(request.args.args).toContainEqual({name: 'page', value: 0});
		expect(document.querySelector('#comment-list-container-abc')?.querySelectorAll('li:not(.first)')).toHaveLength(2);
		expect(document.querySelector('#comment-link-abc')?.getAttribute('aria-expanded')).toBe('true');
	});

	it('hides the area and clears the textarea when collapsed', async () => {
		(fetchOne as jest.Mock).mockResolvedValue(fragment());

		init(options);
		await click('comment-link-abc');
		(document.querySelector('#dlg-content-abc')!).value = 'draft';
		await click('comment-link-abc');

		expect(document.querySelector('#comment-ctrl-abc')?.style.display).toBe('none');
		expect((document.querySelector('#dlg-content-abc')!).value).toBe('');
	});

	it('posts a comment and appends only the newest comment, keeping those already shown', async () => {
		(fetchOne as jest.Mock)
			.mockResolvedValueOnce(fragment(1, 2))
			.mockResolvedValueOnce([{id: 3}])
			.mockResolvedValueOnce(fragment(1, 2, 3));

		init(options);
		await click('comment-link-abc');
		(document.querySelector('#dlg-content-abc')!).value = '  Hello  ';
		await click('comment-action-post-abc');

		const add = (fetchOne as jest.Mock).mock.calls[1][0];
		expect(add.methodname).toBe('core_comment_add_comments');
		expect(add.args.comments[0]).toMatchObject({
			contextlevel: 'course',
			instanceid: 2,
			component: 'block_comments',
			area: 'page_comments',
			itemid: 0,
			content: 'Hello',
		});
		expect(document.querySelectorAll('.comment-list > li:not(.first)')).toHaveLength(3);
		expect(document.querySelector('#comment-3-abc')).not.toBeNull();
		expect((document.querySelector('#dlg-content-abc')!).value).toBe('');
		expect((document.querySelector('#dlg-content-abc')!).disabled).toBe(false);
	});

	it('does not call the web service for an empty comment', async () => {
		(fetchOne as jest.Mock).mockResolvedValue(fragment());

		init(options);
		await click('comment-link-abc');
		(document.querySelector('#dlg-content-abc')!).value = ' '.repeat(3);
		await click('comment-action-post-abc');

		expect(fetchOne).toHaveBeenCalledTimes(1);
	});

	it('deletes a comment and removes only its node', async () => {
		(fetchOne as jest.Mock)
			.mockResolvedValueOnce(fragment(1, 2))
			.mockResolvedValueOnce([]);

		init(options);
		await click('comment-link-abc');
		await click('comment-delete-abc-1');

		const del = (fetchOne as jest.Mock).mock.calls[1][0];
		expect(del).toEqual({methodname: 'core_comment_delete_comments', args: {comments: [1]}});
		expect(document.querySelector('#comment-1-abc')).toBeNull();
		expect(document.querySelector('#comment-2-abc')).not.toBeNull();
	});

	it('loads the requested page from a pagination link', async () => {
		(fetchOne as jest.Mock)
			.mockResolvedValueOnce({
				html: `${fragment(1).html}<a href="#" id="comment-page-abc-1">2</a>`,
			})
			.mockResolvedValueOnce(fragment(9));

		init(options);
		await click('comment-link-abc');
		await click('comment-page-abc-1');

		const request = (fetchOne as jest.Mock).mock.calls[1][0];
		expect(request.args.args).toContainEqual({name: 'page', value: 1});
		expect(document.querySelector('#comment-9-abc')).not.toBeNull();
	});

	it('registers handlers without reloading when autostart is set', () => {
		document.querySelector('#comment-list-container-abc')!.innerHTML = fragment(1).html;

		init({...options, autostart: true});

		expect(fetchOne).not.toHaveBeenCalled();
		expect(document.querySelector('#comment-ctrl-abc')?.style.display).toBe('block');
	});
});
