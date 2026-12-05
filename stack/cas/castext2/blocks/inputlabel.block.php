<?php
// This file is part of STACK, distributed under the GNU GPL v3 or later.
defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/../block.interface.php');

/**
 * Author-written accessible input names, resolved after question instantiation.
 * @package qtype_stack
 * @copyright 2026 Oleksandr Kulkov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stack_cas_castext2_inputlabel extends stack_cas_castext2_block {
    /** {@inheritdoc} */
    public function compile($format, $options): ?MP_Node {
        $class = ($this->params['hidden'] ?? 'false') === 'true' ? ' class="accesshide"' : '';
        $body = new MP_List([new MP_String('%root'),
            new MP_String('<span id="[[inputlabelid:' . $this->params['input'] . ']]"' . $class . '>')]);
        foreach ($this->children as $child) {
            $compiled = $child->compile($format, $options);
            if ($compiled !== null) {
                $body->items[] = $compiled;
            }
        }
        $body->items[] = new MP_String('</span>');
        return $body;
    }

    /** {@inheritdoc} */
    public function is_flat(): bool {
        return false;
    }

    /** {@inheritdoc} */
    public function validate_extract_attributes(): array {
        return [];
    }

    /** {@inheritdoc} */
    public function validate(&$errors = [], $options = []): bool {
        $name = $this->params['input'] ?? '';
        $types = $options['input-label-types'] ?? [];
        $supported = ['algebraic', 'numerical', 'string', 'units', 'dropdown', 'boolean',
            'textarea', 'notes', 'equiv', 'matrix', 'varmatrix'];
        if (!isset($types[$name]) || !in_array($types[$name], $supported, true)
                || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name)
                || !in_array($this->params['hidden'] ?? 'false', ['true', 'false'], true)
                || array_diff(array_keys($this->params), ['input', 'hidden'])) {
            $errors[] = new $options['errclass'](
                'inputlabel requires a supported input in question text and an optional hidden="true" or "false".',
                $options['context'] . '/' . $this->position['start'] . '-' . $this->position['end']);
            return false;
        }
        $inline = true;
        $this->callbackRecurse(static function ($child) use (&$inline) {
            if ($child instanceof self || $child instanceof stack_cas_castext2_special_ioblock) {
                $inline = false;
            }
            if ($child instanceof stack_cas_castext2_special_raw
                    && preg_match('~</?(?:address|article|aside|blockquote|button|details|dialog|div|dl|dt|dd|fieldset'
                        . '|figure|figcaption|footer|form|h[1-6]'
                        . '|header|hr|input|li|main|nav|ol|p|pre|section|select|table|textarea|ul)\\b~i',
                        $child->content)) {
                $inline = false;
            }
            return true;
        });
        if (!$inline) {
            $errors[] = new $options['errclass']('inputlabel requires inline content.',
                $options['context'] . '/' . $this->position['start'] . '-' . $this->position['end']);
            return false;
        }
        return true;
    }
}
