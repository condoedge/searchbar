<?php

namespace Kompo\Searchbar\Http\Controllers;

use Kompo\Searchbar\Conditions\Contracts\InvalidConditionException;
use Kompo\Searchbar\Conditions\Editor\ConditionEditor;
use Kompo\Searchbar\Conditions\Editor\ConditionEditorState;

/**
 * A ConditionField's change: the posted condition and rows, the change applied, the editor rendered again.
 */
class ConditionFieldController
{
    public function __invoke()
    {
        // From the query string only: the body is the host form, whose fields may use any name.
        $name = request()->query('cf_name');
        $model = request()->query('cf_model');
        $action = request()->query('cf_action');
        $path = request()->query('cf_path') ?? '';

        if (!is_string($name) || $name === '' || !is_string($model) || !in_array($action, ConditionEditorState::ACTIONS, true)
            || !is_string($path) || !preg_match('/^(\d+(-\d+)*)?$/', $path)) {
            abort(422);
        }

        try {
            $state = ConditionEditorState::fromRequest($name, $model, (bool) request()->query('cf_search'))->apply($action, $path);
        } catch (InvalidConditionException) {
            abort(422);
        }

        return (new ConditionEditor($state))->render();
    }
}
