/** @jest-environment jsdom */

import { init } from '../../amd/src/ace_editor.js';

/**
 * A minimal Ace editor: commands with Ace's default Tab and Shift+Tab, and events.
 *
 * @returns {Object} The mock editor.
 */
const mockEditor = () => {
    const handlers = {};
    const commandHandlers = {};
    const input = document.createElement('textarea');
    const original = { indent: jest.fn(() => 'indented'), outdent: jest.fn(() => 'outdented') };
    const editor = {
        original,
        setTheme: jest.fn(),
        setOptions: jest.fn(),
        session: { setMode: jest.fn(), setValue: jest.fn(), on: jest.fn() },
        resize: jest.fn(),
        getValue: jest.fn(() => 'updated content'),
        focus: jest.fn(),
        textInput: { getElement: () => input },
        on: (name, f) => {
            handlers[name] = f;
        },
        fire: (name) => handlers[name](),
        commands: {
            byName: {
                indent: { name: 'indent', bindKey: { win: 'Tab', mac: 'Tab' }, exec: original.indent },
                outdent: { name: 'outdent', bindKey: { win: 'Shift-Tab', mac: 'Shift-Tab' }, exec: original.outdent },
            },
            addCommand: jest.fn((command) => {
                editor.commands.byName[command.name] = command;
            }),
            on: (name, f) => {
                commandHandlers[name] = f;
            },
        },
        // Run a command as Ace does: exec, then afterExec. Returns false when Ace leaves the key to the browser.
        run: (name) => {
            const command = editor.commands.byName[name];
            const result = command.exec(editor, {});
            commandHandlers.afterExec({ command });
            return result;
        },
    };
    return editor;
};

describe('ace_editor.js Integration Layer', () => {
    beforeEach(() => {
        // Set up the Moodle global variables environment
        global.M = {
            cfg: {
                wwwroot: 'http://localhost'
            }
        };

        // Mock ResizeObserver for JSDOM environment
        global.ResizeObserver = jest.fn().mockImplementation(() => ({
            observe: jest.fn(),
            unobserve: jest.fn(),
            disconnect: jest.fn(),
        }));

        // Mock the global Ace framework API exposed after shimming
        global.ace = {
            config: { set: jest.fn(), setModuleUrl: jest.fn() },
            edit: jest.fn(() => mockEditor()),
        };

        // Match JSDOM references to global scope expectations
        window.ace = global.ace;

        // 1. Mock RequireJS configuration manager
        global.require = Object.assign(
            jest.fn((modules, successCallback, errorCallback) => {
                // Instantly execute async callbacks to move the Promise forward
                if (successCallback) {
                    setTimeout(successCallback, 0);
                }
            }),
            {
                config: jest.fn()
            }
        );

        // Bind reference explicitly so window.require matches implementation layout
        window.require = global.require;

        // Render clean, mock state HTML fields inside the document context
        document.body.innerHTML = '<textarea id="id_test" data-ace="true">initial</textarea>';
    });

    test('init() configures AMD require, builds custom shims, and handles UI swapping', async () => {
        // Run the initialization runner
        await init();

        // 2. Validate RequireJS Configuration Setup
        expect(window.require.config).toHaveBeenCalledWith(
            expect.objectContaining({
                paths: {
                    'ace/ace': 'http://localhost/question/type/stack/ace/ace',
                    'qtype_stack/mode-stack': 'http://localhost/question/type/stack/ace_stack/mode-stack'
                },
                shim: {
                    'ace/ace': { exports: 'ace' },
                    'qtype_stack/mode-stack': { deps: ['ace/ace'], exports: 'ace' }
                }
            })
        );

        // 3. Validate Module Core Loading Sequence Execution
        expect(window.require).toHaveBeenCalledWith(['ace/ace'], expect.any(Function), expect.any(Function));
        expect(window.require).toHaveBeenCalledWith(['qtype_stack/mode-stack'], expect.any(Function), expect.any(Function));

        // 4. Validate Standard DOM Transform Manipulations
        const textarea = document.getElementById('id_test');
        expect(textarea.style.display).toBe('none');
        expect(document.querySelector('.stack-ace-wrapper')).toBeTruthy();
        expect(global.ace.edit).toHaveBeenCalled();
    });

    test('Esc then Tab, or Ctrl+M, lets Tab leave the editor (issue 2019)', async () => {
        document.body.innerHTML = '<label for="id_test">Question variables</label>' +
            '<textarea id="id_test" data-ace="true">initial</textarea>';
        await init();
        const editor = global.ace.edit.mock.results[0].value;
        const original = editor.original;

        // Tab and Shift+Tab indent and outdent as before.
        expect(editor.run('indent')).toBe('indented');
        expect(editor.run('outdent')).toBe('outdented');

        // Esc then Tab, or Esc then Shift+Tab: the command declines, so the browser moves focus.
        editor.run('stackEscapeToLeave');
        expect(editor.run('indent')).toBe(false);
        editor.run('stackEscapeToLeave');
        expect(editor.run('outdent')).toBe(false);
        expect(original.indent).toHaveBeenCalledTimes(1);
        expect(original.outdent).toHaveBeenCalledTimes(1);

        // Esc only affects the next key.
        expect(editor.run('indent')).toBe('indented');
        editor.run('stackEscapeToLeave');
        editor.run('outdent');
        expect(editor.run('indent')).toBe('indented');

        // Ctrl+M toggles Tab moving focus, and announces it.
        editor.run('stackToggleTabMovesFocus');
        expect(editor.run('indent')).toBe(false);
        expect(editor.run('indent')).toBe(false);
        expect(document.querySelector('[role="status"]').textContent).toBe('editortabmovesfocus');
        editor.run('stackToggleTabMovesFocus');
        expect(editor.run('indent')).toBe('indented');
        expect(document.querySelector('[role="status"]').textContent).toBe('editortabindents');

        // The keys are bound as expected.
        expect(editor.commands.byName.stackEscapeToLeave.bindKey).toEqual({ win: 'Esc', mac: 'Esc' });
        expect(editor.commands.byName.stackToggleTabMovesFocus.bindKey).toEqual({ win: 'Ctrl-M', mac: 'Ctrl-M' });
        expect(editor.commands.byName.indent.bindKey).toEqual({ win: 'Tab', mac: 'Tab' });
    });

    test('the editor is labelled, and shows how to leave it while focused', async () => {
        document.body.innerHTML = '<label for="id_test">Question variables</label>' +
            '<textarea id="id_test" data-ace="true">initial</textarea>';
        await init();
        const editor = global.ace.edit.mock.results[0].value;
        const input = editor.textInput.getElement();
        const label = document.querySelector('label');

        expect(input.getAttribute('aria-labelledby')).toBe(label.id);
        const hint = document.getElementById(input.getAttribute('aria-describedby'));
        expect(hint.textContent).toBe('editorkeyboardhelp');
        expect(hint.hidden).toBe(true);
        editor.fire('focus');
        expect(hint.hidden).toBe(false);
        editor.fire('blur');
        expect(hint.hidden).toBe(true);

        label.click();
        expect(editor.focus).toHaveBeenCalled();
    });
});
