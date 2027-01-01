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
 * GEAR 3D assignment submission editor and read-only viewer.
 *
 * @module     assignsubmission_gear/editor
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {mount} from 'mod_gear/embed';
import {resolveSource} from 'filter_gear/viewer';
import {getStrings} from 'core/str';

const MAX_POINTS = 30;

/**
 * Load localized UI strings for the GEAR annotation editor.
 *
 * @returns {Promise<Object>}
 */
const loadUiStrings = async() => {
    const keys = ['clicktoannotate', 'nopoints', 'pointprefix', 'pointtitle', 'pointnote', 'focuspoint', 'removepoint'];
    const vals = await getStrings(keys.map((key) => ({key, component: 'assignsubmission_gear'})));
    const map = {};
    keys.forEach((k, i) => {
        map[k] = vals[i];
    });
    return map;
};

/**
 * Safely parse saved gear-v1 JSON.
 *
 * @param {string} raw
 * @returns {Object|null}
 */
const parseSaved = (raw) => {
    if (!raw) {
        return null;
    }
    try {
        const obj = JSON.parse(raw);
        return obj && typeof obj === 'object' ? obj : null;
    } catch (e) {
        return null;
    }
};

/**
 * Render the list of annotation points using DOM APIs.
 *
 * @param {HTMLElement} listEl
 * @param {Array} points
 * @param {Object} viewer
 * @param {Object} str
 * @param {boolean} editable
 * @param {Function} onSync
 */
const renderList = (listEl, points, viewer, str, editable, onSync) => {
    listEl.textContent = '';
    if (!points.length) {
        const empty = document.createElement('div');
        empty.className = 'assignsubmission_gear_hint';
        empty.textContent = str.nopoints;
        listEl.appendChild(empty);
        return;
    }
    points.forEach((pt, idx) => {
        const card = document.createElement('div');
        card.className = 'assignsubmission_gear_item';
        const row = document.createElement('div');
        row.className = 'assignsubmission_gear_item_row';

        const badge = document.createElement('strong');
        badge.textContent = `#${idx + 1}`;
        row.appendChild(badge);

        if (editable) {
            const titleIn = document.createElement('input');
            titleIn.type = 'text';
            titleIn.className = 'form-control form-control-sm';
            titleIn.placeholder = str.pointtitle;
            titleIn.value = pt.title || '';
            titleIn.addEventListener('input', () => {
                pt.title = titleIn.value;
                onSync();
            });
            row.appendChild(titleIn);
        } else {
            const titleSpan = document.createElement('span');
            titleSpan.textContent = pt.title || `${str.pointprefix} ${idx + 1}`;
            row.appendChild(titleSpan);
        }

        const focusBtn = document.createElement('button');
        focusBtn.type = 'button';
        focusBtn.className = 'btn btn-sm btn-outline-secondary';
        focusBtn.textContent = str.focuspoint;
        focusBtn.addEventListener('click', () => {
            viewer.setMarkers(points, idx);
            viewer.focus(pt.position);
        });
        row.appendChild(focusBtn);

        if (editable) {
            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-sm btn-outline-danger';
            delBtn.textContent = str.removepoint;
            delBtn.addEventListener('click', () => {
                points.splice(idx, 1);
                viewer.setMarkers(points, -1);
                onSync();
                renderList(listEl, points, viewer, str, editable, onSync);
            });
            row.appendChild(delBtn);
        }
        card.appendChild(row);

        if (editable) {
            const noteIn = document.createElement('textarea');
            noteIn.className = 'form-control form-control-sm';
            noteIn.rows = 2;
            noteIn.placeholder = str.pointnote;
            noteIn.value = pt.text || '';
            noteIn.addEventListener('input', () => {
                pt.text = noteIn.value;
                onSync();
            });
            card.appendChild(noteIn);
        } else if (pt.text) {
            const noteP = document.createElement('div');
            noteP.textContent = pt.text;
            card.appendChild(noteP);
        }
        listEl.appendChild(card);
    });
};

/**
 * Mount the interactive GEAR 3D annotation editor inside the submission form.
 *
 * @param {string} hostId
 * @param {string} fieldName
 */
export const initEditor = async(hostId, fieldName) => {
    const host = document.getElementById(hostId);
    const input = document.querySelector(`input[name="${fieldName}"]`);
    if (!host || !input) {
        return;
    }
    const {model: defaultSource = 'library:mechanical_gearbox.glb', clip: defaultClip = ''} =
        JSON.parse(host.dataset.settings || '{}');
    const str = await loadUiStrings();
    const saved = parseSaved(input.value);
    const source = (saved && saved.source) || defaultSource;
    const clip = (saved && saved.clip !== undefined) ? saved.clip : defaultClip;
    const points = (saved && Array.isArray(saved.points)) ? saved.points.slice(0, MAX_POINTS) : [];
    const url = resolveSource(source);
    if (!url) {
        return;
    }

    host.textContent = '';
    const hint = document.createElement('div');
    hint.className = 'assignsubmission_gear_hint';
    hint.textContent = str.clicktoannotate;
    const stage = document.createElement('div');
    stage.className = 'assignsubmission_gear_stage';
    const listEl = document.createElement('div');
    listEl.className = 'assignsubmission_gear_list';
    host.append(hint, stage, listEl);

    const sync = () => {
        input.value = JSON.stringify({schema: 'gear-v1', source, clip, points});
    };
    let viewer = null;
    viewer = await mount(stage, {
        url,
        clip,
        autorotate: false,
        onpick: (name, mesh, hit) => {
            if (!hit || points.length >= MAX_POINTS) {
                return;
            }
            points.push({
                title: `${str.pointprefix} ${points.length + 1}`,
                text: '',
                part: name || '',
                position: [
                    Math.round(hit.point.x * 10000) / 10000,
                    Math.round(hit.point.y * 10000) / 10000,
                    Math.round(hit.point.z * 10000) / 10000,
                ],
            });
            viewer.setMarkers(points, points.length - 1);
            sync();
            renderList(listEl, points, viewer, str, true, sync);
        },
    });
    viewer.setMarkers(points, -1);
    renderList(listEl, points, viewer, str, true, sync);
};

/**
 * Mount the read-only GEAR 3D viewer for grading and review.
 *
 * @param {string} hostId element with data-payload
 */
export const initViewer = async(hostId) => {
    const host = document.getElementById(hostId);
    const saved = parseSaved(host?.dataset.payload);
    if (!host || !saved || !saved.source) {
        return;
    }
    const url = resolveSource(saved.source);
    if (!url) {
        return;
    }
    const str = await loadUiStrings();
    const points = Array.isArray(saved.points) ? saved.points : [];
    host.textContent = '';
    const stage = document.createElement('div');
    stage.className = 'assignsubmission_gear_stage';
    const listEl = document.createElement('div');
    listEl.className = 'assignsubmission_gear_list';
    host.append(stage, listEl);

    const viewer = await mount(stage, {
        url,
        clip: saved.clip || '',
        autorotate: false,
    });
    viewer.setMarkers(points, -1);
    renderList(listEl, points, viewer, str, false, null);
};
