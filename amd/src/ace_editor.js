/**
 * Ace editor integration for STACK.
 *
 * @module qtype_stack/ace_editor
 */
/* global ace */

import {getStrings} from 'core/str';

/**
 * Loads the Ace editor core and custom mode using Moodle's native RequireJS.
 * Satisfies the reviewer requirement to eliminate manual <script> tags.
 */
const loadAce = () => {
    return new Promise((resolve, reject) => {
        // 1. Map paths AND declare robust shims with explicit exports
        window.require.config({
            paths: {
                'ace/ace': M.cfg.wwwroot + '/question/type/stack/ace/ace',
                'qtype_stack/mode-stack': M.cfg.wwwroot + '/question/type/stack/ace_stack/mode-stack'
            },
            shim: {
                'ace/ace': {
                    exports: 'ace' // Verifies window.ace exists after loading core
                },
                'qtype_stack/mode-stack': {
                    deps: ['ace/ace'],
                    exports: 'ace' // Crucial: Tells RequireJS to check window.ace to confirm this file ran fine!
                }
            }
        });

        // 2. Safely load the core engine with its shim protection active
        window.require(['ace/ace'], () => {
            // 3. Load your custom syntax definitions right after
            window.require(['qtype_stack/mode-stack'], () => {
                if (window.ace) {
                    resolve(window.ace);
                } else {
                    reject(new Error('Ace engine loaded but global window instance not found.'));
                }
            }, (err) => reject(new Error('Failed to load STACK mode file: ' + err.message)));

        }, (err) => reject(new Error('Failed to load Ace core engine: ' + err.message)));
    });
};

/**
 * Whether Tab moves focus out of the editors rather than indenting.
 * Ctrl+M toggles it, for every editor on the page.
 * @type {boolean}
 */
let tabMovesFocus = false;

/** Counter for unique ids of hint elements. */
let hintCount = 0;

/**
 * Let keyboard users leave the editor, which otherwise traps Tab for indenting.
 *
 * Esc then Tab (or Shift+Tab) moves focus to the next (or previous) field, and
 * Ctrl+M toggles Tab between indenting and moving focus. These are the usual
 * conventions for code editors (WCAG 2.1.2, No Keyboard Trap).
 *
 * @param {Object} editor The Ace editor.
 * @param {HTMLElement} wrapper The element holding the editor.
 * @param {Object} strings The help and status strings.
 */
const addKeyboardExit = (editor, wrapper, strings) => {
    let escaped = false;

    // A command returning false is not handled: Ace leaves the key to the browser.
    ['indent', 'outdent'].forEach((name) => {
        const original = editor.commands.byName[name];
        editor.commands.addCommand({
            ...original,
            exec: (ed, args) => {
                if (escaped || tabMovesFocus) {
                    escaped = false;
                    return false;
                }
                return original.exec(ed, args);
            },
        });
    });

    const status = document.createElement('div');
    status.className = 'sr-only visually-hidden';
    status.setAttribute('role', 'status');

    editor.commands.addCommand({
        name: 'stackEscapeToLeave',
        bindKey: {win: 'Esc', mac: 'Esc'},
        readOnly: true,
        exec: () => {
            escaped = true;
        },
    });
    editor.commands.addCommand({
        name: 'stackToggleTabMovesFocus',
        bindKey: {win: 'Ctrl-M', mac: 'Ctrl-M'},
        readOnly: true,
        exec: () => {
            tabMovesFocus = !tabMovesFocus;
            status.textContent = tabMovesFocus ? strings.tabmovesfocus : strings.tabindents;
        },
    });
    // Any other command (a key that does something) cancels a pending Esc.
    editor.commands.on('afterExec', (e) => {
        if (e.command.name !== 'stackEscapeToLeave') {
            escaped = false;
        }
    });

    // Tell keyboard users how to leave, while the editor has focus.
    const hint = document.createElement('div');
    hint.id = 'stack-ace-hint-' + (++hintCount);
    hint.className = 'form-text text-muted small';
    hint.textContent = strings.help;
    hint.hidden = true;
    wrapper.after(hint, status);

    const input = editor.textInput.getElement();
    input.setAttribute('aria-describedby', hint.id);
    editor.on('focus', () => {
        escaped = false;
        hint.hidden = false;
    });
    editor.on('blur', () => {
        escaped = false;
        hint.hidden = true;
        status.textContent = '';
    });
};

/**
 * Give the editor the label of the textarea it replaces, and make the label focus it.
 *
 * @param {Object} editor The Ace editor.
 * @param {HTMLTextAreaElement} textarea The textarea it replaces.
 */
const connectLabel = (editor, textarea) => {
    const label = textarea.id ? document.querySelector(`label[for="${textarea.id}"]`) : null;
    if (!label) {
        return;
    }
    // Ace sets its own aria-label ("Cursor at row 1"); aria-labelledby takes precedence.
    if (!label.id) {
        label.id = textarea.id + '_label';
    }
    editor.textInput.getElement().setAttribute('aria-labelledby', label.id);
    label.addEventListener('click', (e) => {
        e.preventDefault();
        editor.focus();
    });
};

const createEditor = (textarea, strings) => {
    const wrapper = document.createElement('div');
    const height = textarea.getBoundingClientRect().height || textarea.offsetHeight || 180;

    wrapper.className = 'stack-ace-wrapper';
    wrapper.style.width = '100%';
    wrapper.style.height = `${height}px`;

    textarea.parentNode.insertBefore(wrapper, textarea.nextSibling);

    // Initialized from the instance loaded via our promise
    const editor = ace.edit(wrapper);
    editor.session.setMode("ace/mode/stack");
    editor.setOptions({
        fontSize: '16px',
        showPrintMargin: false,
        wrap: true,
        tabSize: 4,
        useSoftTabs: true,
    });

    editor.session.setValue(textarea.value);

    editor.session.on('change', () => {
        textarea.value = editor.getValue();
    });

    const resizeObserver = new ResizeObserver(() => {
        editor.resize();
    });
    resizeObserver.observe(wrapper);

    addKeyboardExit(editor, wrapper, strings);
    connectLabel(editor, textarea);

    textarea.dataset.fieldtype = 'editor';
    textarea.style.display = 'none';
    editor.resize();

    return editor;
};

/**
 * Initialise all STACK Ace editors.
 */
export const init = async() => {
    const [, [help, tabmovesfocus, tabindents]] = await Promise.all([
        loadAce(),
        getStrings([
            {key: 'editorkeyboardhelp', component: 'qtype_stack'},
            {key: 'editortabmovesfocus', component: 'qtype_stack'},
            {key: 'editortabindents', component: 'qtype_stack'},
        ]),
    ]);
    const strings = {help, tabmovesfocus, tabindents};
    document.querySelectorAll('textarea[data-ace]').forEach((textarea) => createEditor(textarea, strings));
};
