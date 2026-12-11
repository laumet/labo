<?php
// fields hidden from some users by a plugin (LABO_FIELD_RESTRICTED, labo_field_access_mask)
require_once __DIR__ . '/field_access.php';
function stringToSession ($tab) {
    global $db, $see_as;

    foreach($tab as $k => $v) {
        // "ROLE=>di": 1 if the user has the role di, else 0 (roles of the user previewed by "see as", labo_view_roles)
        // e.g. request_where "(:is_di = 1 OR tb.class_id = :class)" with request_values {"is_di": "ROLE=>di", ...}
        if (is_string($v) && strpos($v, 'ROLE=>') === 0) {
            $tab[$k] = in_array(substr($v, 6), labo_view_roles(), true) ? 1 : 0;
            continue;
        }
        // "VIEW_DATE=>": the date the content is shown at (Y-m-d, today by default, labo_view_date); one placeholder per
        // use, e.g. request_where ":d BETWEEN COALESCE(tb.entry_date, '1000-01-01') AND COALESCE(tb.leaving_date, '9999-12-31')"
        if (is_string($v) && $v === 'VIEW_DATE=>') {
            $tab[$k] = labo_view_date();
            continue;
        }
        // "VIEW_DATE_ALL=>": 1 in the check of a write (modules/inc/row_scope.php), else 0: the rows of the module are those
        // of the date, a row of another date can still be saved, e.g. ":va = 1 OR :vd BETWEEN ..." (readme)
        if (is_string($v) && $v === 'VIEW_DATE_ALL=>') {
            $tab[$k] = !empty($GLOBALS['labo_view_date_all']) ? 1 : 0;
            continue;
        }
        if (strpos($v, 'SESSION=>') !== false) {
            $session = explode('|', substr($v, 9));
            if (is_countable($session)) {
                $tab[$k] = $_SESSION[$session[0]];
                if ($see_as && $session[0] == 'user') {
                    $tab[$k] = $see_as;
                }
                
                if (count($_SESSION[$session[0]]) > 1) {
                    for ($i_s = 1 ; $i_s < count($session); $i_s++) {
                        $tab[$k] = $tab[$k][$session[$i_s]];
                    }
                }
            }
        }
    }
    return $tab;
}

function addFilter($display, $type) {
    $display = json_decode($display, true);
    $filter = '';
    switch ($type) {
        case 'standard':
            $filter .= '<filter>';
            $filter .= '<select id="filter_select">';
            $filter .= '<option selected value="none" >Filtre sur toutes les colonnes</option>';
            $options_filter = '';
            $options_order = '';
            foreach($display as $v) {
                // not the buttons opening a module (no value shown)
                if (isset($v['column_name']) && !(isset($v['input']['type']) && $v['input']['type'] === 'module')) {
                    // translated label: {"fr": "Niveau", "en": "Level"} (labo_text, inc/basis_functions.php)
                    $option = '<option value="' . $v['column_name'] . '"' . (isset($v['label']) ? labo_text_attr($v['label']) : '') . '>';
                    $option .= isset($v['label']) ? labo_text($v['label']) : $v['column_name'];
                    $options_filter .= $option . '</option>';
                    if ($v['input']['type'] != 'checkboxes' && $v['input']['type'] != 'db_checkboxes') {
                       $options_order .= $option . '</option>';
                    }
                }
            }
            $filter .= $options_filter;
            $filter .= '</select>';
            $filter .= '<input id="filter_value" type="text" placeholder="filtrer" />';

            // add sorter
            $filter .= '<select id="sorter_select">';
            $filter .= '<option selected value="none" >Tri par colonne</option>';
            $filter .= $options_order;
            $filter .= '</select>';
            $filter .= '<sorterindicator class="hidden" ></sorterindicator>';
            $filter .= '</filter>';
            break;
    }
    return $filter;
}

function addFormat ($format, $row_format) {
    $add_format = '';
    if (!isset($format['type'])) { return; }
    switch ($format['type']) {
        case 'newline' :
            if ($row_format == 'column') {
                $add_format .= '</div><div class="column">';
            } else if ($row_format == 'row') {
                $add_format .= '</div><div class="row">';
            }
            break;
        default :
            if (strpos($format['type'], 0, 1) == '<') {
                $add_format .= $format['type'];
            }
    }
    return $add_format;
}

$inputs_memo = [];
// content of the css_include / js_include columns of the generator (paths relative to modules/)
// "file:name" or "file-name" => content of the file generator/<dir>/name (never outside of this folder)
// $any_path (css, as before): "file-path" can also be any file path
// otherwise the column contains the code itself
function generatorIncludeContent($include, $dir, $any_path = false) {
    if ($include === null || $include === '') {
        return '';
    }
    $name = substr($include, 5);
    if (strpos($include, 'file:') === 0 || strpos($include, 'file-') === 0) {
        $folder = realpath('generator/' . $dir);
        $file = realpath('generator/' . $dir . '/' . $name);
        if ($folder && $file && strpos($file, $folder . DIRECTORY_SEPARATOR) === 0 && is_file($file)) {
            return file_get_contents($file);
        }
        if ($any_path && is_file($name)) {
            return file_get_contents($name);
        }
        // missing file: nothing (the name is not code)
        return '';
    }
    if ($any_path && $name !== '' && is_file($name)) {
        return file_get_contents($name);
    }
    return stripcslashes($include);
}

// options for the values of a select that are not in its list (input option keep_unknown_value)
// $known: values of the options already created; $value: string or array (multiple)
function unknownValuesOptions($value, $known) {
    $options = '';
    $values = is_array($value) ? $value : array($value);
    foreach($values as $v) {
        if ($v === null || $v === '' || in_array((string) $v, array_map('strval', $known), true)) {
            continue;
        }
        $v = htmlspecialchars($v, ENT_QUOTES);
        $options .= '<option value="' . $v . '" selected data-unknown_value>⚠️ ' . $v . '</option>';
    }
    return $options;
}

// input ai: shown as its "as" input (text, textarea, number), the button "generate with AI" is added by js/field_opener.js
//   "input": {"type": "ai", "as": "textarea", "prompt": "Describe {name} in two sentences.", "edit_prompt": true}
//   prompt: optional, plain text or one per language; {column} = value of this column in the row (read in the page)
//   edit_prompt: the user can change the prompt before generating (always when there is no prompt)
// data-ai is written only when the field can be edited
function labo_ai_input_format ($input, $editable) {
    $as = isset($input['as']) && in_array($input['as'], array('text', 'textarea', 'number'), true) ? $input['as'] : 'text';
    $prompt = isset($input['prompt']) && (is_string($input['prompt']) || is_array($input['prompt'])) ? $input['prompt'] : '';
    $edit_prompt = $prompt === '' || $prompt === array()
        || (isset($input['edit_prompt']) && filter_var($input['edit_prompt'], FILTER_VALIDATE_BOOLEAN));
    $input['type'] = $as;
    if ($editable) {
        $attributes = isset($input['attributes']) && is_array($input['attributes']) ? $input['attributes'] : array();
        $attributes['data-ai'] = htmlspecialchars(json_encode(array('format' => $as, 'prompt' => $prompt, 'edit' => $edit_prompt), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
        $input['attributes'] = $attributes;
    }
    return $input;
}

function createInput($format, $value, $table, $row, $edit, $can_be_edited = true, $extra_condition = false) {
    global $db, $inputs_memo, $display_mode;

    if (isset($format['input']['type']) && $format['input']['type'] === 'ai') {
        $format['input'] = labo_ai_input_format($format['input'], $edit && $can_be_edited);
    }

    // encrypted column (name ending with _enc) without key or not readable: shown, never editable
    if (isset($format['column_name']) && labo_enc_column($format['column_name']) && ($value === LABO_ENC_LOCKED || !labo_enc_available())) {
        $can_be_edited = false;
        // a number field can't show 🔒
        if ($value === LABO_ENC_LOCKED && $format['input']['type'] === 'number') {
            $format['input']['type'] = 'text';
        }
    }

    // FIELD ACCESS (modules/inc/field_access.php): a field the user can't see shows "🔒 restricted", read only, never
    // sent back (no input); data-field: the stored cell (table:row:column) for the plugins (e.g. confidential)
    global $labo_field_flags;
    $field_key = isset($format['field_key']) && is_string($format['field_key']) ? $format['field_key'] : '';
    $field_flag = $field_key !== '' && isset($labo_field_flags[$field_key]) ? $labo_field_flags[$field_key] : '';
    if (defined('LABO_FIELD_RESTRICTED') && $value === LABO_FIELD_RESTRICTED) {
        $format['input'] = array('type' => 'display');
        $value = html_entity_decode(labo_t('field_restricted'), ENT_QUOTES, 'UTF-8');
        $field_flag = 'hidden';
    }

    $elt = '';
    $cond = false;
    if ($format['input']['type'] != 'hidden') {
        $elt .= '<div';
        if ($field_key !== '') {
            $elt .= ' data-field="' . htmlspecialchars($field_key, ENT_QUOTES, 'UTF-8') . '"' . ($field_flag !== '' ? ' data-field-access="' . $field_flag . '"' : '');
        }
        if (isset($format['container'])) {
            if (isset($format['container']['class'])) {
                $elt .= ' class="' . $format['container']['class'] . '"';
            } else if (
                isset($format['container']['class_on_condition']) &&
                isset($format['container']['class_on_condition']['class']) &&
                is_array($format['container']['class_on_condition']) &&
                isset($format['container']['class_on_condition']['conditions']) &&
                isset($format['container']['class_on_condition']['conditions_type']) &&
                is_array($format['container']['class_on_condition']['conditions'])
            ) {
                switch ($format['container']['class_on_condition']['conditions_type']) {
                    case 'not_or' :
                        // check all conditions like or and reverse result (not)
                        foreach($format['container']['class_on_condition']['conditions'] as $c) {
                            if ($c == 'null' && ($extra_condition == 0 || $extra_condition == null)) {
                                $cond = true;
                            } else if ($c == $extra_condition) {
                                $cond = true;
                            }
                        }
                        $cond = !$cond;       
                        break;
                }
                if ($cond && $display_mode != 'table') {
                    $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
                }
            }
        }
        $elt .= ' >';
    }
    $id_elt = $table . '_' . $format['column_name'] . '_' . $row;
    $value_encoded = false;

    // create label if label !
    // a plain text or one text per language: {"fr": "Niveau", "en": "Level"} (labo_text, inc/basis_functions.php)
    if (isset($format['label']) && $format['label'] != null & $format['label'] != '' && $display_mode != 'table') {
        $label = $format['label'] !== '-' ? labo_text($format['label']) : '';
        $label_attr = $format['label'] !== '-' ? labo_text_attr($format['label']) : '';
        if ($format['input']['type'] != 'radio' && $format['input']['type'] != 'display_on_db') {
            $elt .= '<label for="' . $id_elt . '"' . $label_attr . ' >' . $label . '</label>';
        } else {
            $elt .= '<div class="label"' . $label_attr . '>' . $label . '</div>';
        }

        if ($value != null) {
            $value = htmlentities($value);
            $value_encoded = true;
        }
    }

    // width of the field: "width": "20vw" in the input of the display (labo_input_width), a style on the field
    // (with a style of attributes: added before it); the json and lang_text openers take it (js/field_opener.js)
    $input_width = labo_input_width($format['input']);
    if ($input_width !== null) {
        $input_attributes = isset($format['input']['attributes']) && is_array($format['input']['attributes']) ? $format['input']['attributes'] : array();
        $input_attributes['style'] = 'width: ' . $input_width . ';' . (isset($input_attributes['style']) ? ' ' . $input_attributes['style'] : '');
        $format['input']['attributes'] = $input_attributes;
    }

    $attributes = false;
    if (isset($format['input']['attributes']) &&
        is_array($format['input']['attributes']) &&
        is_countable($format['input']['attributes']) &&
        count($format['input']['attributes']) > 0
    ) {
        $attributes = '';
        foreach($format['input']['attributes'] as $k => $a) {
            if (strlen($attributes) > 0) {
                $attributes .= ' ';
            }
            $attributes .= $k . '="' . $a . '"';
        }
    }

    // create input
    switch ($format['input']['type']) {
        case 'hidden' :
            $elt .= '<input type="hidden" name="' .$format['column_name'] . '" value="' . $value . '" />';
            break;
        case 'display' :
        case 'mailto' :
            $mailto = false;
            if ($format['input']['type'] == 'mailto') {
                $mailto = true;
                $elt .= '<a href="mailto:' . $value . '" >';
            }

            $elt .= '<div id="' . $id_elt . '" class="input_type_display';
            if ($cond && $display_mode == 'table') {
                $elt .= ' ' . $format['container']['class_on_condition']['class'];
            }
            $elt .= '" column="' . $format['column_name'] . '" name="' .$format['column_name'] . '"';
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' >';
            if ($value != '' && $value != '' ) {
                // a text per language (column of a lang_text, closed json @langs): the text of the page language
                $elt .= labo_display_text(htmlspecialchars_decode($value));
            }
            $elt .= '</div>';
            if ($mailto) {
                $elt .= '<input type="hidden" value="'. $value . '" name="username" />';
                $elt .= '</a>';
            }
            break;
        case 'display_on_db':
            $elt .= '<div id="' . $id_elt . '" column="' . $format['column_name'] . '" class="input_type_display on_db';
            if ($cond && $display_mode == 'table') {
                $elt .= ' ' . $format['container']['class_on_condition']['class'];
            }
            $elt .= '" >';
            if ($value != null && $value != '' && isset($format['input']['content_table']) && isset($format['input']['content_on_field']) && isset($format['input']['content_display'])) {
                // get content on $value
                $d_display = $db->prepare('SELECT * FROM ' . $format['input']['content_table'] . ' WHERE ' . $format['input']['content_on_field'] . ' = :' . $format['input']['content_on_field']);
                $d_display->execute(array($format['input']['content_on_field'] => $value));
                // encrypted columns (_enc) read in clear, like the other reads
                $display = labo_decrypt_row($d_display->fetch());
                $d_display->closeCursor();

                if ($display && is_countable($format['input']['content_display']) && count($format['input']['content_display']) > 0) {
                    foreach($format['input']['content_display'] as $d_d) {
                        if (substr($d_d, 0, 1) == '_') {
                            switch (substr($d_d, 1)) {
                                case 'space':
                                    $elt .= ' ';
                                    break;
                                case 'newline' :
                                    $elt .= '<br />';
                                    break;
                                default :
                                    $elt .= substr($d_d, 1);    
                            }
                        } else if (array_key_exists($d_d, $display)) {
                            // a title per language ({"fr": ..., "en": ...}): the text of the page language
                            $elt .= labo_display_text($display[$d_d]);
                        }
                    }
                }
            }
            $elt .= '</div>';
            break;
        case 'text' :
            $elt .= '<input id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" type="text" value="' . $value . '"';
            if (isset($format['input']['function'])) {
                $elt .= ' data_func="' . $format['input']['function'] . '"';
            }
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            $elt .= ' />';
            break;
         case 'tel':
            $elt .= '<input id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" type="tel" value="' . $value . '"';
            if (isset($format['input']['function'])) {
                $elt .= ' data_func="' . $format['input']['function'] . '"';
            }
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            $elt .= ' />';
            break;
        case 'date' :
            // date picker of the browser; the value is saved as YYYY-MM-DD (DATE column; empty: NULL, save_row.php)
            $date_value = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? substr($value, 0, 10) : '';
            $elt .= '<input id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" type="date" value="' . $date_value . '"';
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' />';
            break;
        case 'number' :
            $elt .= '<input id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" type="number" value="' . $value . '"';
            if (isset($format['input']['function'])) {
                $elt .= ' data_func="' . $format['input']['function'] . '"';
            }
            if (isset($format['input']['min'])) {
                $elt .= ' min="' . $format['input']['min'] . '"';
            }
            if (isset($format['input']['max'])) {
                $elt .= ' max="' . $format['input']['max'] . '"';
            }
            if (isset($format['input']['step'])) {
                $elt .= ' step="' . $format['input']['step'] . '"';
            }
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' />';
            break;
        case 'text_empty' :
            $elt .= '<input id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" type="text"';
            if ($function) {
                $elt .= ' data_func="' . $function . '"';
            }
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' />';
            break;
        case 'select' :
            $elt .= '<select id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '"';
             if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' >';
            // compare the options with the value saved in the db (not encoded by the label)
            if ($value_encoded) {
                $value = html_entity_decode($value);
            }
            // prepare case of select with attribute mutliple
            $multiple = false;
            if (isset($format['input']['attributes']) && (in_array('multiple', $format['input']['attributes']) || array_key_exists('multiple', $format['input']['attributes']))) {
                $multiple = true;
                $value = explode(',', $value);
            }

            $known_values = [];
            if (isset($format['input']['options']) && is_countable($format['input']['options'])) {
                foreach($format['input']['options'] as $s_o) {
                    $elt .= '<option';
                    if ($multiple) {
                    $selected = in_array($s_o['value'], $value) ? ' selected' : '';
                    } else {
                        $selected = $s_o['value'] == $value ? ' selected' : '';
                    }
                    if (isset($s_o['value'])) {
                        $elt .= ' value="' . $s_o['value'] . '"' . $selected;
                        $known_values[] = $s_o['value'];
                    }
                    if (isset($s_o['attributes']) && is_countable($s_o['attributes'])) {
                        // list of attributes ["disabled"] or object {"data-x": "y"}
                        foreach($s_o['attributes'] as $s_k => $s_a) {
                            $elt .= is_int($s_k) ? ' ' . $s_a : ' ' . $s_k . '="' . $s_a . '"';
                        }
                    }
                    // text: plain or one per language {"fr": "Oui", "en": "Yes"} (labo_text, inc/basis_functions.php)
                    $elt .= (isset($s_o['text']) ? labo_text_attr($s_o['text']) : '') . '>';
                    if (isset($s_o['text'])) { $elt .= labo_text($s_o['text']); };
                    $elt .= "</option>";
                }
            }
            if (!empty($format['input']['keep_unknown_value'])) {
                $elt .= unknownValuesOptions($value, $known_values);
            }
            $elt .= "</select>";
            break;
         case 'checkbox' :
            $elt .= '<checkboxes';
            $cb_checked = 'checked';
            $cb_unchecked = 'unchecked';
            if (isset($format['input']['format']) && $format['input']['format'] != null && $format['input']['format'] != '' && strpos($format['input']['format'], '#') !== false) {
                $checkbox_format = explode('#', $format['input']['format']);
                $cb_checked = $checkbox_format[0];
                $cb_unchecked = $checkbox_format[1];
            }

            if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            $elt .= '><input id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" type="checkbox" ';
            if ($value == $cb_checked) {
                $elt .= ' checked';
            }
            if (isset($format['input']['function'])) {
                $elt .= ' data_func="' . $format['input']['function'] . '"';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' /></checkboxes>';
            break;
        case 'radio' :
            $buttons = $format['input']['content'];

            $elt .= '<radiobox class="radio_buttons';
            if ($cond && $display_mode == 'table') {
                $elt .= ' ' . $format['container']['class_on_condition']['class'];
            }
            $elt .= '" name="' . $format['column_name'] . '">';
            // name and ids of the radios unique in the page: two modules can show the same column of the same row id
            // (a radio group is all the radios of the page with the same name); the column is in the attribute column
            $radio_group = $format['column_name'] . '_' . $row . '_' . bin2hex(random_bytes(4));
            foreach($buttons as $radio_key => $radio_value) {
                $checked = false;
                if ($radio_key == $value) {
                        $checked = true;
                } else if (($value == '' || $value == null || !$value) &&
                    isset($format['input']['select_if_null']) &&
                    $format['input']['select_if_null'] == $radio_key) {
                    $checked = true;
                }
                $elt .= '<div>';
                // label: plain or one per language {"fr": "Oui", "en": "Yes"} (labo_text, inc/basis_functions.php)
                $elt .= '<label for="' . $radio_group . '_' . $radio_key . '"' . labo_text_attr($radio_value) . ' >' . labo_text($radio_value) . '</label>';
                $elt .= '<input id="' . $radio_group . '_' . $radio_key . '" table="' . $table . '" row="' . $row . '" column="' . $format['column_name'] . '" name="' . $radio_group . '" type="radio" value="' . $radio_key . '"';
                if (!$edit || !$can_be_edited) {
                    $elt .= ' disabled';
                }
                if ($checked) {
                    $elt .= ' checked';
                }
                if ($attributes) {
                    $elt .= ' ' . $attributes;
                }
                $elt .= ' />'; // close input
                $elt .= '</div>'; // close button div
            }
            $elt .= '</radiobox>'; // close buttons div
            break;
        case 'textarea' :
            $elt .= '<textarea id="' .$id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '"';
            $elt .= isset($format['input']['rows']) ? ' rows="' . $format['input']['rows'] . '"' : '';
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' >';
            $elt .= $value;
            $elt .= '</textarea>';
            break;
        case 'text_editor':
            $elt .= '<div class="text_editor';
            if ($cond && $display_mode == 'table') {
                $elt .= ' ' . $format['container']['class_on_condition']['class'];
            }
            $elt .= '" id="' . $id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '"';
            if ($input_width !== null) {
                $elt .= ' style="width: ' . $input_width . '"';
            }
            if (isset($format['input']['placeholder'])) {
                $elt .= 'placeholder="' . htmlspecialchars(labo_text($format['input']['placeholder']), ENT_QUOTES, 'UTF-8') . '"' . labo_text_attr($format['input']['placeholder'], 'placeholder') . ' ';
            }

            if ($value != null && $value != '') {
                $elt .= 'content="' . $value . '" ';
            }
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            $elt .= '>';
            $elt .= '<div id="te_' . $id_elt . '" ></div>';
            $elt .= '</div>';
            break;
        case 'db_selector':
            // first check if job already done...
            $selector = $format['input'];
            $selector_content = false;
            if (isset($inputs_memo[$table . '_' . $format['column_name']])) {
                $selector_content = $inputs_memo[$table . '_' . $format['column_name']];
            } else {
                // get content in db
                // check if all is ok
                if (!isset($selector['table']) || !isset($selector['option_text_on'])) {
                    $elt .= '<div>ERROR db_selector: missing datas</div>';
                    break;
                }
                // create query
                $request = 'SELECT ';
                $request .= isset($selector['select']) ? ' ' . $selector['select'] : ' *';
                $request .= ' FROM ' . $selector['table'];
                // no_logical_delete: source without logical_delete column (ex. information_schema.tables)
                $conditions = [];
                if (isset($selector['where'])) {
                    $conditions[] = $selector['where'];
                }
                if (empty($selector['no_logical_delete'])) {
                    $conditions[] = 'logical_delete = 0';
                }
                $request .= count($conditions) > 0 ? ' WHERE ' . implode(' AND ', $conditions) : '';
                $request .= isset($selector['order']) ? ' ORDER BY ' . $selector['order'] : '';
                $request .= isset($selector['limit']) ? ' LIMIT ' . $selector['limit'] : '';
                $d_selector = $db->prepare($request);
                // execute query
                if (isset($selector['request_values'])) {
                    $d_selector->execute(stringToSession($selector['request_values']));
                } else {
                    $d_selector->execute();
                }

                // get content
                $selector_content = labo_decrypt_rows($d_selector->fetchAll());
                if (!isset($selector['where'])) {
                    $inputs_memo[$table . '_' . $format['column_name']] = $selector_content;
                }
            }
            if ($selector_content === false) {
                $elt .= '<div>ERROR db_selector: request failed ' . json_encode($d_selector->errorInfo()) . ' - ' . $request . '</div>';
                break;
            }
            $in_case_of_null = true;
            if (count($selector_content) == 0 && isset($selector['in_case_of_null']) && $selector['in_case_of_null'] == 'disabled') {
                $in_case_of_null = false;
            } 

            // define select
            $elt .= '<select id="' . $id_elt . '" table="' . $table . '" row="' . $row . '" column="' . $format['column_name'] . '" name="' . $format['column_name'] . '"';
            if ($cond && $display_mode == 'table') {
                $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
            }
            if (!$edit || !$can_be_edited || !$in_case_of_null) {
                    $elt .= ' disabled';
                }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' >';
            // define first option
            $disabled = ' disabled';
            if (isset($selector['null_allowed'])) {
                $disabled = '';
                if (!empty($selector['null_allowed'])) {
                    $selector['placeholder'] = $selector['null_allowed'];
                }
            }
            $elt .= '<option ' . $disabled . ' value=""';
            $elt .= $value && $value != '' && $value != null && $value != 0 ? '' : ' selected';
            // placeholder / null_allowed: plain or one text per language (labo_text)
            $elt .= (isset($selector['placeholder']) ? labo_text_attr($selector['placeholder']) : '') . ' >';
            $elt .= isset($selector['placeholder']) ? labo_text($selector['placeholder']) : 'Veuillez choisir';
            $elt .= '</option>';
            // compare the options with the value saved in the db (not encoded by the label)
            if ($value_encoded) {
                $value = html_entity_decode($value);
            }
            // prepare case of select with attribute mutliple
            $multiple = false;
            if (isset($selector['attributes']) && (in_array('multiple', $selector['attributes']) || array_key_exists('multiple', $selector['attributes'])) && $value != '' && $value != null) {
                $multiple = true;
                $value = explode(',', $value);
            }
            // define all options
            $known_values = [];
            foreach ($selector_content as $k => $v) {
                if ($multiple) {
                    $selected = in_array($v[$selector['value_on']], $value) ? ' selected' : '';
                } else {
                    $selected = $v[$selector['value_on']] == $value ? ' selected' : '';
                }
                $option_value = isset($selector['value_on']) ? $v[$selector['value_on']] : $v['id'];
                $known_values[] = $option_value;
                $option_content = '';
                if (is_array($selector['option_text_on'])) {
                    $separator = !empty($selector['option_text_on_separator']) ? $selector['option_text_on_separator'] : ' ';
                    $insert_before_next_if_not_null = '';
                    $insert_before_next = '';
                    $next = true;
                    foreach($selector['option_text_on'] as $option_text) {
                        $next = $next ? false : true;

                        $option_content .= strlen($option_content) > 0 ? $separator : '';
                        
                        $insert_before_next = '';
                        
                        if (substr($option_text, 0, 1 ) == '_') {
                            $insert_before_next_if_not_null = substr($option_text, 1);
                            $next = true;
                        }

                        if (substr($option_text, 0, 1 ) == '|') {
                            $option_content .= substr($option_text, 1);
                        } else if (!$next) {
                            $option_content .= $option_text != '' && $option_text != null ? $insert_before_next_if_not_null . labo_text($v[$option_text]) : '';
                            $insert_before_next_if_not_null = '';
                        }
                    }
                    $option_lang_attr = '';
                } else {
                    // a column saved by lang_text / closed json @langs: text of the page language, the others for the switcher
                    $option_content = labo_text($v[$selector['option_text_on']]);
                    $option_lang_attr = labo_text_attr($v[$selector['option_text_on']]);
                }
                $elt .= '<option value="' . $option_value . '"' . $selected . $option_lang_attr;
                if (isset($selector['set_data_infos']))  {
                    $elt .= ' data-' . $selector['set_data_infos'] . '=\'' . json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '\'';
                }
                 $elt .= ' >' . $option_content . '</option>';
            }
            if (isset($selector['last_options']) && is_array($selector['last_options'])) {
                foreach($selector['last_options'] as $o) {
                    if (isset($o['content'])) {
                        $elt .= '<option ';
                        if (isset($o['value'])) {
                            $elt .= 'value="' . $o['value'] . '" ';
                            if ($o['value'] == $value) {
                                $elt .= ' selected';
                            }
                        }
                        $elt .= labo_text_attr($o['content']) . '>' . labo_text($o['content']) . '</option>';
                        if (isset($o['value'])) {
                            $known_values[] = $o['value'];
                        }
                    }
                }
            }
            if (!empty($selector['keep_unknown_value'])) {
                $elt .= unknownValuesOptions($value, $known_values);
            }
            $elt .= '</select>';
            break;
        case 'db_checkboxes':
             // first check if job already done...
            $checkboxes = $format['input'];
            if (isset($inputs_memo[$table . '_' . $format['column_name']])) {
                $checkboxes_content = $inputs_memo[$table . '_' . $format['column_name']];
            } else {
                // get content in db
                // check if all is ok
                if (!isset($checkboxes['table']) || !isset($checkboxes['values_on'])  || !isset($checkboxes['save_method']) || !isset($checkboxes['save_method']['type'])) {
                    $elt .= '<div>ERROR db_checkboxes: missing datas</div>';
                    break;
                }
                // create query
                $request = 'SELECT ';
                $request .= isset($checkboxes['select']) ? $checkboxes['select'] : '*';
                $request .= ' FROM ' . $checkboxes['table'];
                $request .= isset($checkboxes['where']) ? ' WHERE ' . $checkboxes['where'] : '';
                $request .= isset($checkboxes['order']) ? ' ORDER BY ' . $checkboxes['order'] : '';
                $request .= isset($checkboxes['limit']) ? ' LIMIT ' . $checkboxes['limit'] : '';
                $d_checkboxes = $db->prepare($request);
                // execute query
                if (isset($checkboxes['request_values'])) {
                    // check if any value is to be treated:
                    $request_values = stringToSession($checkboxes['request_values']);
                    $d_checkboxes->execute($request_values);
                } else {
                    $d_checkboxes->execute();
                }
                // get content
                $checkboxes_content = labo_decrypt_rows($d_checkboxes->fetchAll());
                $inputs_memo[$table . '_' . $format['column_name']] = $checkboxes_content;
            }
            if (!$checkboxes_content || !is_countable($checkboxes_content) || count($checkboxes_content) < 1) {
                $elt .= '<div>ERROR db_checkboxes: request failed</div>';
                break;
            }
            
            // define values
            $values_defined_array = [];
            switch ($checkboxes['save_method']['type']) {
                case 'implode' :
                case 'explode' :
                    if (!isset($checkboxes['save_method']['attribute'])) {
                        $elt .= '<div>ERROR db_checkboxes : save_method not well defined</div>';
                    }
                    $values_defined_array = $value != '' && $value != null ? explode($checkboxes['save_method']['attribute'], $value) : [];
                    break;
                default : 
                    $elt .= '<div>ERROR db_checkboxes : save_method not yet build</div>';
                    break;
            }
            if ($display_mode != 'table') {
                // define group of checkboxes
                $elt .= '<checkboxes id="' . $id_elt . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" ';
                if ($cond && $display_mode == 'table') {
                    $elt .= ' class="' . $format['container']['class_on_condition']['class'] . '"';
                }
                if (isset($checkboxes['save_method'])) {
                    $elt .= 'save_method=\'' . json_encode($checkboxes['save_method']) . '\' ';
                }
                $elt .= '>';
            }
            $start = 0;
            foreach ($checkboxes_content as $k => $cb) {
                $elt .= $start > 0 ? '</div>' : '';
                if ($display_mode == 'table') {
                    if ($start > 0 ) {
                        $elt .= '<div>';
                    } else {
                        $elt .= '<checkboxes_in_table id="' . $id_elt . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" class="hidden" ';
                        if (isset($checkboxes['save_method'])) {
                            $elt .= 'save_method=\'' . json_encode($checkboxes['save_method']) . '\' ';
                        }
                        $elt .= '></checkboxes_in_table>';
                            
                    }
                } 
                $elt .=  $display_mode != 'table' ? '<div class="horizontal" >' : '';
                $elt .= '<input name="' . $format['column_name'] . '_|_' . $cb[$checkboxes['values_on']] . '" id="cb_' . $table . '_' . $row . '_' . $k . '" type="checkbox" value="' . $cb[$checkboxes['values_on']] . '" ';
                // text_on / title_on: a column saved by lang_text / closed json @langs is translated (labo_text)
                if (isset($checkboxes['title_on']) && isset($cb[$checkboxes['title_on']]) && $cb[$checkboxes['title_on']] != '') {
                    $elt .= 'title="' . htmlspecialchars(labo_text($cb[$checkboxes['title_on']]), ENT_QUOTES) . '"' . labo_text_attr($cb[$checkboxes['title_on']], 'title') . ' ';
                }
                if (!$edit || !$can_be_edited) {
                    $elt .= ' disabled';
                }
                if (in_array($cb[$checkboxes['values_on']], $values_defined_array)) {
                    $elt .= 'checked ';
                }
                if ($display_mode == 'table') {
                    $elt .= ' checkbox_in_table="' . $id_elt .'"';
                }

                $elt .= '>';                    
                if ($display_mode != 'table') {
                    $cb_label_content = isset($checkboxes['text_on']) ? $cb[$checkboxes['text_on']] : $cb[$checkboxes['values_on']];
                    $elt .= '<label for="cb_' . $table . '_' . $row . '_' . $k . '"' . labo_text_attr($cb_label_content) . ' >' . labo_text($cb_label_content) . '</label>';
                }
                $start++;
            }
            $elt .= $display_mode != 'table' ? '</checkboxes>' : '';
            break;
        case 'module' :
            // button opening another module in a splash, filtered on the value of this field (js/module_splash.js)
            // nothing when the user can't view the module or the value is empty
            $target = labo_module_target(isset($format['input']['module']) ? $format['input']['module'] : '');
            if ($target === null || $value === null || $value === '') {
                break;
            }
            $module_on = isset($format['input']['on']) && is_string($format['input']['on']) && $format['input']['on'] !== '' ? $format['input']['on'] : 'id';
            $module_text = isset($format['input']['text']) && $format['input']['text'] !== '' ? $format['input']['text'] : $target['title'];
            $module_langs = labo_text_langs($module_text);
            $elt .= '<span class="module_opener" role="button" id="' . $id_elt . '" data-module="' . (int) $target['id'] . '"'
                . ' data-on="' . htmlspecialchars($module_on, ENT_QUOTES, 'UTF-8') . '"'
                . ' data-value="' . ($value_encoded ? $value : htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8')) . '"'
                . labo_text_attr($module_langs ? array_map(function ($t) { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }, $module_langs) : null)
                . '>' . htmlspecialchars(labo_text($module_text), ENT_QUOTES, 'UTF-8') . '</span>';
            break;
        case 'lang_text' :
            // text in several languages: plain text (same for all) or {"fr": "...", "en": "..."}
            // a hidden input, shown closed by js/field_opener.js: the splash has one row per language (LABO_LANGS)
            $elt .= '<input class="lang_text" type="hidden" id="' . $id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' . $format['column_name'] . '" value="' . ($value_encoded ? $value : htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8')) . '"';
            if (!$edit || !$can_be_edited) {
                $elt .= ' disabled';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            $elt .= ' />';
            break;
        case 'json' :
            $elt .= '<textarea class="json_editor';
            if ($cond && $display_mode == 'table') {
                $elt .= ' ' . $format['container']['class_on_condition']['class'];
            }
            $elt .= '" id="' . $id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '"';
            if (!$edit || !$can_be_edited) {
                    $elt .= ' disabled';
            }
            if ($attributes) {
                $elt .= ' ' . $attributes;
            }
            if (isset($format['input']['placeholder'])) {
                $elt .= 'placeholder="' . htmlspecialchars(labo_text($format['input']['placeholder']), ENT_QUOTES, 'UTF-8') . '"' . labo_text_attr($format['input']['placeholder'], 'placeholder') . ' ';
            }
            // closed json: the opener (js/field_opener.js) shows one field per key
            if (isset($format['input']['keys'])) {
                $json_keys = labo_json_keys($format['input']['keys']);
                if ($json_keys) {
                    $elt .= ' data-keys="' . htmlspecialchars(json_encode($json_keys), ENT_QUOTES, 'UTF-8') . '"';
                }
            }
            $elt .= '>';
            if ($value != null && $value != '') {
                $elt .= $value;
            }
            $elt .= "</textarea>";
            break;
        case 'file' :
            $elt .= '<input type="file" id="' . $id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '"';
            if ($attributes) {
                if ($value != '' && $value != null && $value) {
                    // remove required attribute
                    $attributes = str_replace('required', '', $attributes);
                    // remove double spaces
                    $attributes = str_replace('  ', ' ', $attributes);
                }
                $elt .= $attributes;
            }
            $elt .= ' >';
            if ($value != '' && $value != null && $value) {
                $elt .= '<a href="' . labo_url('file_swap.php') . '?f=' . $row . '" >' . $value . '</a>';
            }
            break;
        case 'thumb' :
            $elt .= '<img id="' . $id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '"';
            if ($value == 'doc') {
                $elt .= ' src="icons/doc.svg" ';
            } else if ($value != null && strlen($value) > 1){
                $elt .= ' src="data:image/jpeg;base64,' . $value . '" ';
            }
            $elt .= '/>';
            break;
        case 'file_list' : 
            $elt .= '<div class="horizontal" ><edit function="editFileList" data-file_list_id="' . $id_elt . '" row="' . $row . '" ></edit>';
            $elt .= '<input type="hidden" id="' . $id_elt . '" column="' . $format['column_name'] . '" table="' . $table . '" row="' . $row . '" name="' .$format['column_name'] . '" value="' . $value . '" />';
            $elt .= '<listfilegalery  row="' . $row . '" >';
            $elt .= fileList($value, isset($format['display']) ? $format['display'] : null);
            $elt .= '</listfilegalery>';
            $elt .= '</div>';
            break;
    }
    if ($format['input']['type'] != 'hidden') {
        $elt .= '</div>';
    }
    return $elt;
}

// page_with_modules: the rights of the user for a module replace the can_* of its generator line
// (null if the user can't view the module); see modules/inc/page_modules.php
function labo_apply_module_rights ($selector) {
    if (!$selector || !isset($selector['id']) || !isset($_SESSION['authorized'][(int) $selector['id']])) {
        return null;
    }
    $rights = $_SESSION['authorized'][(int) $selector['id']];
    $selector['can_edit'] = $rights['can_edit'];
    $selector['can_add'] = $rights['can_add'];
    $selector['can_delete'] = $rights['can_delete'];
    // a past view date: read only (inc/basis_functions.php labo_view_date_read_only)
    if (labo_view_date_read_only()) {
        $selector['can_edit'] = 0;
        $selector['can_add'] = 0;
        $selector['can_delete'] = 0;
    }
    return $selector;
}

// MODULE IN A SPLASH (input type "module", js/module_splash.js) ///////////////////////////////////////
// a button of a row opens another module in a splash, filtered on a value of the row:
//   {"column_name": "id", "label": "Fiche", "input": {"type": "module", "module": "student_card", "on": "id", "text": "Ouvrir"}}
//   module: id or text_id of the generator line opened; on: column of its table equal to the value of column_name
//   (default id); text: text of the button (plain or {"fr": ..., "en": ...}, default: title of the module)

// generator line opened by an input module (id or text_id) if the user can view it, else null
function labo_module_target ($ref) {
    global $db;
    static $cache = array();
    $ref = is_int($ref) ? (string) $ref : (is_string($ref) ? trim($ref) : '');
    if ($ref === '') {
        return null;
    }
    if (!array_key_exists($ref, $cache)) {
        // by id when only digits, else by text_id (never id = 'text': MySQL would compare the number at the start of the text)
        $d_target = $db->prepare('SELECT id, title, user_type FROM generator WHERE ' . (ctype_digit($ref) ? 'id' : 'text_id') . ' = :ref AND COALESCE(logical_delete, 0) = 0');
        $d_target->execute(array('ref' => $ref));
        $target = $d_target->fetch(PDO::FETCH_ASSOC);
        $d_target->closeCursor();
        $cache[$ref] = $target && labo_module_can_view($target) ? $target : null;
    }
    return $cache[$ref];
}

// same rule as check_hability.php: a module of the session (menu, or page_with_modules: module_permissions),
// or (single_generator_per_page) a generator line with a numeric user_type below the level of the user
function labo_module_can_view ($generator) {
    $id = (int) $generator['id'];
    if (isset($_SESSION['authorized'][$id])) {
        return true;
    }
    if (labo_page_mode()) {
        return false;
    }
    $level = intval($generator['user_type']);
    return $level !== 0 && isset($_SESSION['roles']['max_level']) && $_SESSION['roles']['max_level'] > $level;
}

// page_with_modules: a page of the user showing the module (the row actions of the splash send it, check_hability.php)
function labo_module_page ($generator_id) {
    if (!isset($_SESSION['authorized_pages']) || !is_array($_SESSION['authorized_pages'])) {
        return null;
    }
    foreach ($_SESSION['authorized_pages'] as $page_id => $modules) {
        if (in_array((int) $generator_id, array_map('intval', array_column($modules, 'generator_id')), true)) {
            return (int) $page_id;
        }
    }
    return null;
}

// width of a field (input of the display, "width"): a CSS length (20vw, 15em, 200px, 50%...) or auto, null if none or not valid;
// not for the kinds without one field to size (checkboxes, radios, hidden, module...)
const LABO_INPUT_WIDTH_TYPES = array('text', 'tel', 'number', 'text_empty', 'select', 'textarea', 'text_editor', 'db_selector', 'json', 'lang_text', 'ai', 'display', 'mailto');
function labo_input_width ($input) {
    if (!is_array($input) || !isset($input['width'], $input['type']) || !in_array($input['type'], LABO_INPUT_WIDTH_TYPES, true)) {
        return null;
    }
    $width = trim((string) $input['width']);
    if (preg_match('/^\d{1,4}(\.\d{1,3})?$/', $width)) {
        $width .= 'px';
    }
    return preg_match('/^(auto|\d{1,4}(\.\d{1,3})?(px|em|rem|vw|vh|%|ch))$/', $width) ? $width : null;
}

// columns of a module in table mode shown on a phone (main.css PHONE): the entries of the display with "phone": true,
// else the first two shown (with a label and an input not hidden, as the header)
function labo_phone_columns ($display) {
    $display = is_array($display) ? $display : json_decode((string) $display, true);
    $chosen = array();
    $shown = array();
    foreach (is_array($display) ? $display : array() as $d) {
        if (!is_array($d) || !isset($d['column_name'], $d['label'], $d['input']['type']) || $d['input']['type'] === 'hidden') {
            continue;
        }
        $shown[] = $d['column_name'];
        if (!empty($d['phone'])) {
            $chosen[] = $d['column_name'];
        }
    }
    return count($chosen) > 0 ? $chosen : array_slice($shown, 0, 2);
}

// column of a content filter, null if refused: a column name, id or a column shown by the module (display),
// so that a filter never tells anything about a column the module doesn't show
function labo_content_filter_column ($display, $column) {
    if (!is_string($column) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $column)) {
        return null;
    }
    if ($column === 'id') {
        return $column;
    }
    $display = is_array($display) ? $display : json_decode((string) $display, true);
    if (is_array($display)) {
        foreach ($display as $d) {
            if (is_array($d) && isset($d['column_name']) && $d['column_name'] === $column) {
                return $column;
            }
        }
    }
    return null;
}

// COLUMNS PER ROLE: an entry of display with "roles": ["di", "sa"] is only for the users with one of these roles;
// for the others the column is neither shown (header, rows, form, filter, sorter) nor written (save_row.php)
// super-admins (sa) see every column; a "see as" preview uses the roles of the user previewed
// readme: "Columns per role"

// roles of the user the content is made for: the user previewed by "see as" (get_content.php), else the logged-in user
function labo_view_roles () {
    global $see_as;
    $list = array();
    if (is_array($see_as) && array_key_exists('roles', $see_as)) {
        $list = explode(',', (string) $see_as['roles']);
    } else if (isset($_SESSION['roles']) && is_array($_SESSION['roles'])) {
        foreach ($_SESSION['roles'] as $k => $r) {
            if ($k !== 'max_level') {
                $list[] = $r;
            }
        }
    }
    $roles = array();
    foreach ($list as $r) {
        $r = trim((string) $r);
        if ($r !== '' && !in_array($r, $roles, true)) {
            $roles[] = $r;
        }
    }
    return $roles;
}

// the entry of display is for these roles (no "roles" or an empty list: for everybody)
function labo_display_entry_allowed ($entry, $roles) {
    if (!is_array($entry) || !isset($entry['roles'])) {
        return true;
    }
    $for = is_array($entry['roles']) ? $entry['roles'] : explode(',', (string) $entry['roles']);
    $for = array_values(array_filter(array_map(function ($r) { return trim((string) $r); }, $for), function ($r) { return $r !== ''; }));
    if (count($for) === 0 || in_array('sa', $roles, true)) {
        return true;
    }
    return count(array_intersect($for, $roles)) > 0;
}

// display without the entries the roles can't see: JSON in, JSON out (generator.display), array in, array out
// $roles: null = labo_view_roles()
function labo_display_for_roles ($display, $roles = null) {
    $is_json = !is_array($display);
    if ($is_json && ($display === null || $display === '')) {
        return $display;
    }
    $entries = $is_json ? json_decode((string) $display, true) : $display;
    if (!is_array($entries)) {
        return $display;
    }
    $roles = $roles === null ? labo_view_roles() : $roles;
    $kept = array();
    $removed = false;
    foreach ($entries as $k => $entry) {
        if (labo_display_entry_allowed($entry, $roles)) {
            $kept[$k] = $entry;
        } else {
            $removed = true;
        }
    }
    if (!$is_json) {
        return $kept;
    }
    return $removed ? json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $display;
}

// generator line with the display of the roles (defineContent, defineRow, defineEmptyRow)
function labo_selector_for_roles ($selector) {
    if (is_array($selector) && isset($selector['display'])) {
        $selector['display'] = labo_display_for_roles($selector['display']);
    }
    return $selector;
}

// content of a module for a splash (to_do get_content + module_splash): the module, filtered on filter_on = filter_value
// text shown by the inputs display and display_on_db: a plain value as it is; a text per language
// ({"fr": ..., "en": ...}, saved by lang_text or a closed json @langs) gives the text of the page language, in a span
// the language switcher changes without reload (data-lang-text, js/labo_basis.js labTranslate)
function labo_display_text ($value) {
    if ($value === null) {
        return '';
    }
    if (labo_text_langs($value) === null) {
        return (string) $value;
    }
    return '<span' . labo_text_attr($value) . '>' . labo_text($value) . '</span>';
}

function labo_module_splash_content ($index) {
    global $content, $labo_content_filter;
    if (!ctype_digit((string) $index)) {
        exit('ko-request_not_valid (module splash)');
    }
    $on = isset($_POST['filter_on']) && is_string($_POST['filter_on']) ? $_POST['filter_on'] : '';
    $value = isset($_POST['filter_value']) && is_string($_POST['filter_value']) ? $_POST['filter_value'] : '';
    $labo_content_filter = $on !== '' ? array('column' => $on, 'value' => $value) : null;
    $page = labo_page_mode() ? labo_module_page((int) $index) : null;
    $content .= '<module index="' . (int) $index . '"' . ($page !== null ? ' page="' . $page . '"' : '') . ' key="splash_module_' . (int) $index . '">';
    defineContent((int) $index);
    $content .= '</module>';
}

function defineHomePageUser ($user_type) {
    global $content, $db;

    // first get content
    $d_content_tab = array('role_short_name' => $user_type);
    // the homepage tables can be missing (new installation): the default homepage is used
    try {
        $d_content_user_homepage = $db->prepare('
            SELECT pa.*, po.content, po.files FROM labo_homepages AS pa
            INNER JOIN labo_homepages_posts AS po
            ON po.page_id = pa.id
            LEFT JOIN roles AS r
            ON pa.user_type_id = r.id
            WHERE r.role_short_name = :role_short_name
            ORDER BY po.id DESC
            LIMIT 1
        ');
        $d_content_user_homepage->execute($d_content_tab);
        $content_user_homepage = $d_content_user_homepage->fetch();
        $d_content_user_homepage->closeCursor();
    } catch (PDOException $e) {
        $content_user_homepage = false;
    }

    $content .= '<div class="ql-editor labo_homepage">';
    if (!$content_user_homepage) {
        // default homepage: no homepage written for this role
        $content_user_homepage = array(
            'content' => '<h2 data-i18n="homepage.default_title">' . labo_t('homepage.default_title') . '</h2>'
                . '<p data-i18n="homepage.default_text">' . labo_t('homepage.default_text') . '</p>',
            'files' => null
        );
    }

    $plugins = getPluginsRepositories('define_homepage_files_content.php');
    if (is_countable($plugins)) {
        foreach($plugins as $p) {
            include '../plugins/' . $p . '/define_homepage_files_content.php';
        }
    }

    $content .= $content_user_homepage['content'];
    if (!empty($content_user_homepage['files'])) {
        $content .= '<listfilegalery>';
        $content .= fileList($content_user_homepage['files'], 'both', '');
        $content .= '</listfilegalery>';
    }
    $content .= '</div>';
    return;
}

function defineRow ($generator_index, $id_row) {
    global $content, $display_mode, $db;

    // first get content selector
    $d_selector = $db->prepare('SELECT * FROM generator WHERE id = :id');
    $d_selector->execute(array('id' => $generator_index));
    $selector = labo_selector_for_roles($d_selector->fetch(PDO::FETCH_ASSOC));
    $d_selector->closeCursor();

    // check hability
    if (labo_page_mode()) {
        // page_with_modules: rights of the user for this module (module_permissions)
        $selector = labo_apply_module_rights($selector);
        if ($selector === null) {
            exit('ko-not_authorised (csf_module)');
        }
    } else if (!in_array($selector['user_type'], $_SESSION['display_roles'])) {
        // user_type can be integer...
        if ($_SESSION['roles']['max_level'] <= intval($selector['user_type'])) {
                exit('ko-not_authorised (csf_defineContent)');
       }
    }
 
    // module without table: no rows
    if (!empty($selector['file_include'])) {
        exit('ko-request_not_valid (file module)');
    }

    // define display mode
    $display_mode = $selector['form'];

    // define edition possibilities
    $edit = false;
    if ($selector['can_edit'] === 1) {
        $edit = true;
    }
    
    $edit_by_row = false;
    if ($selector['edit_by_row_mode'] === 1) {
        $edit_by_row = true;
    }
   
    $add = false;
    if ($selector['can_add'] === 1) {
        $add = true;
    }
    
    $delete = $selector['can_delete'];

    // a past view date: read only (single_generator_per_page too)
    if (labo_view_date_read_only()) {
        $edit = false;
        $add = false;
        $delete = 0;
    }
    
    $refresh = false;
    if ($selector['can_refresh'] === 1) {
        $refresh = true;
    }

    // run (if existing) plugin "privileges_definition"
    $plugins = getPluginsRepositories('privileges_definition.php');
    if (is_countable($plugins)) {
        foreach($plugins as $p) {
            include '../plugins/' . $p . '/privileges_definition.php';
        }
    }

    $rows = false;
    if (strpos($selector['table_name'], '/plugins/') === false) {
        $request = 'SELECT ';
        if ($selector['request_select'] != null && $selector['request_select'] != '') {
            $request .= $selector['request_select'];
        } else {
            $request .= '*';
        }
        
        $request .= ' FROM ' . $selector['table_name'] . ' AS tb ';

        if ($selector['request_from'] != null && $selector['request_from'] != '') {
            $request .= ' ' . $selector['request_from'] . ' ';
        }

        // tb.id: a join of request_from can have its own column id
        $request .= 'WHERE tb.id = :id_row ';
        if ($selector['request_where'] != null && $selector['request_where'] != '') {
            $request .= 'AND ' . $selector['request_where'] . ' ';
        }

        if ($delete !== 1) {
            $request .= "AND tb.logical_delete <> 1 "; 
        }

        if ($selector['request_order'] != null && $selector['request_order'] != '') {
            $request .= 'ORDER BY ' . $selector['request_order'] . ' ';
        }
        /*
        echo 'ok-' . $request;
        */
        // then get content based on selector
        $d_row = $db->prepare($request);
        if ($selector['request_values'] == null) {
            $d_row->execute(array('id_row' => $id_row));
        } else {
            $where_values = json_decode($selector['request_values'], true);
            $where_values = stringToSession($where_values);
            $where_values['id_row'] = $id_row;
            $d_row->execute($where_values);
        }

        $row = labo_decrypt_row($d_row->fetch(PDO::FETCH_ASSOC));
        if ($row) {
            // fields hidden from the user (modules/inc/field_access.php)
            $row = labo_field_access_mask($db, $selector['table_name'], array($row), $selector['display'])[0] ?? false;
        }

        if ($row) {
            $content = defineRowContent($row, $generator_index, $selector, $edit, $edit_by_row, $add, $delete, $refresh);
        } else {
            $content = 'ko-fail_getting_row';
        }

        return;
        /*
        echo 'ok-';
        var_dump($rows);
        var_dump($d_rows->errorInfo());
        */
    }
}


function defineContent($generator_index) {
    global $content, $see_as, $display_mode, $db, $to_be_highlighted, $highlight_check, $labo_content_filter;

    $global_editing_tools = true; // add end editing tools 
    $content_container = true; // create a container to receive rows and new_rows

    $to_be_highlighted = false;
    $highlight_check = '';

    // first get content selector
    $d_selector = $db->prepare('SELECT * FROM generator WHERE id = :id');
    $d_selector->execute(array('id' => $generator_index));
    $selector = labo_selector_for_roles($d_selector->fetch(PDO::FETCH_ASSOC));
    $d_selector->closeCursor();

    // check hability
    if (labo_page_mode()) {
        // page_with_modules: rights of the user for this module (module_permissions)
        $selector = labo_apply_module_rights($selector);
        if ($selector === null) {
            exit('ko-not_authorised (csf_module)');
        }
    } else if (!in_array($selector['user_type'], $_SESSION['display_roles'])) {
        // user_type can be integer...
        if ($_SESSION['roles']['max_level'] <= intval($selector['user_type'])) {
                exit('ko-not_authorised (csf_defineContent)');
       }
    }
    
    // define edition possibilities
    $edit = false;
    if ($selector['can_edit'] === 1) {
        $edit = true;
    }
    
    $edit_by_row = false;
    if ($selector['edit_by_row_mode'] === 1) {
        $edit_by_row = true;
    }
    
    $add = false;
    if ($selector['can_add'] === 1) {
        $add = true;
    }
    
    $delete = $selector['can_delete'];

    // a past view date: read only (single_generator_per_page too)
    if (labo_view_date_read_only()) {
        $edit = false;
        $add = false;
        $delete = 0;
    }
    
    $refresh = false;
    if ($selector['can_refresh'] === 1) {
        $refresh = true;
    }
    
    /* 
    if ($_SESSION['user']['id'] == 1)
    {
        echo 'ok-<p>Constructor Swap Functions => selector</p><pre>';
        echo 'edit: ' . $edit;
        echo 'edit_by_row: ' . $edit_by_row;
        echo 'add: ' . $add;
        echo 'delete: ' . $delete;
        echo 'refresh: ' . $refresh;
        // exit();
        }
    */

    // run (if existing) plugin "privileges_definition"
    $plugins = getPluginsRepositories('privileges_definition.php');
    if (is_countable($plugins)) {
        foreach($plugins as $p) {
            include '../plugins/' . $p . '/privileges_definition.php';
        }
    }

    // run (if existing) plugin "before_getting_content"
    $plugins = getPluginsRepositories('before_getting_content.php');
    if (is_countable($plugins)) {
        foreach($plugins as $p) {
            include '../plugins/' . $p . '/before_getting_content.php';
        }
    }

    // module without table: only a file (column file_include), no see as, no rows
    if (!empty($selector['file_include'])) {
        require_once __DIR__ . '/save_actions.php';
        $page_file = labo_page_file($selector['file_include']);
        $content .= '<wrapper role="' . $selector['user_type'] . '" content="' . $selector['id'] . '">';
        if (!empty($selector['css_include'])) {
            $content .= '<style>' . generatorIncludeContent($selector['css_include'], 'css', true) . '</style>';
        }
        $content .= $selector['container_start'] . '<h1' . labo_text_attr($selector['title']) . '>' . labo_text($selector['title']) . '</h1>';
        if ($page_file === null) {
            $content .= '<p>' . labo_t('file_include_not_found') . '</p>';
        } else {
            // alone in its function: the variables of the file never change the ones of LABO
            $content .= (function () use ($page_file, $selector, $db) {
                ob_start();
                include $page_file;
                return ob_get_clean();
            })();
        }
        $content .= $selector['container_end'];
        $js_include = isset($selector['js_include']) ? generatorIncludeContent($selector['js_include'], 'js') : '';
        if (trim($js_include) !== '') {
            $content .= '<script type="text/labo-generator" data-generator="' . $selector['id'] . '">' . str_ireplace('</script', '<\/script', $js_include) . '</script>';
        }
        $content .= '</wrapper>';
        return;
    }

    // "see as" for ad and sa management
    if (in_array('ad', $_SESSION['display_roles']) || in_array('sa', $_SESSION['display_roles'])) {
        // create "see as" selector
        // get all user that can see the page
        $req = 'SELECT id, name, lastname FROM users WHERE roles LIKE CONCAT("%", :r , "%")';
        $req_vals = array(':r' => $selector['user_type']);
        /*
        if ($_SESSION['roles'][0] == 'sa') {
            $req .= ' OR roles LIKE CONCAT("%", :t, "%")';
            $req_vals['t'] = 'ad';
        }
        */
        if (isset($selector['generator_see_as']) && $selector['generator_see_as'] != '' && $selector['generator_see_as'] != null) {
            $req .= ' OR roles LIKE CONCAT("%", :u, "%")';
            $req_vals['u'] = $selector['generator_see_as'];
        }
        $req .= ' ORDER BY lastname ASC';
        $d_all_other_users = $db->prepare($req);
        $d_all_other_users->execute($req_vals);
        $all_other_users = $d_all_other_users->fetchAll(PDO::FETCH_ASSOC);

        $content .= '<select name="see_as" basis_user="' . $_SESSION['user']['id'] . '" >';
        $content .= '<option ';
        if (!isset($_POST['see_as']) || $_POST['see_as'] == $_SESSION['user']['id'])
        {
            $content .= 'selected ';
        }
        $content .= 'value="' . $_SESSION['user']['id'] . '" >' .  $_SESSION['user']['name'] . ' ' .  $_SESSION['user']['lastname'] . '</option>';
        // the user seen is always in the list, even if this module is not for this user
        if ($see_as && !in_array($see_as['id'], array_column($all_other_users, 'id'))) {
            $all_other_users[] = $see_as;
        }
        foreach($all_other_users AS $u) {
            if ($u['id'] != $_SESSION['user']['id']) {
                $content .= '<option ';
                if (isset($_POST['see_as']) && $_POST['see_as'] == $u['id'])
                {
                    $content .= 'selected ';
                }
                $content .= ' value="' . $u['id'] . '" >' . $u['lastname'] . ' ' . $u['name'] . '</option>';
            }
        }
        $content .= '</select>'; 
    }

    // module opened in a splash by an input module: only the rows whose column equals the value (labo_module_splash_content)
    $filter_values = array();
    $filter_sql = '';
    $filter_enc = null;
    if (!empty($labo_content_filter)) {
        $filter_column = labo_content_filter_column($selector['display'], $labo_content_filter['column']);
        if ($filter_column === null) {
            exit('ko-request_not_valid (content filter)');
        }
        if (labo_enc_column($filter_column)) {
            // encrypted column: each value has its own cipher, the rows are compared once decrypted (below);
            // request_where of the module (dates...) keeps the number of rows read small
            $filter_enc = $filter_column;
        } else {
            $filter_sql = 'tb.`' . $filter_column . '` = :labo_filter_value';
            $filter_values = array('labo_filter_value' => $labo_content_filter['value']);
        }
    }

    $rows = false;
    if (strpos($selector['table_name'], '/plugins/') === false) {
        $request = 'SELECT ';
        if ($selector['request_select'] != null && $selector['request_select'] != '') {
            $request .= $selector['request_select'];
        } else {
            $request .= '*';
        }
        
        $request .= ' FROM ' . $selector['table_name'] . ' AS tb ';

        if ($selector['request_from'] != null && $selector['request_from'] != '') {
            $request .= ' ' . $selector['request_from'] . ' ';
        }

        $has_where = false;
        if ($selector['request_where'] != null && $selector['request_where'] != '') {
            // with a filter: in brackets, an OR of request_where must not take the filter away
            $request .= $filter_sql !== '' ? 'WHERE (' . $selector['request_where'] . ') ' : 'WHERE ' . $selector['request_where'] . ' ';
            $has_where = true;
        }

        if ($filter_sql !== '') {
            $request .= ($has_where ? 'AND ' : 'WHERE ') . $filter_sql . ' ';
            $has_where = true;
        }

        if ($delete !== 1) {
            $request .= !$has_where ? "WHERE tb.logical_delete != 1 " : "AND tb.logical_delete <> 1 "; 
        }

        if ($selector['request_order'] != null && $selector['request_order'] != '') {
            $request .= 'ORDER BY ' . $selector['request_order'] . ' ';
        }
        /*
        echo 'ok-' . $request;
        */
        // then get content based on selector
        try {
            $d_rows = $db->prepare($request);
            if ($selector['request_values'] == null) {
                $d_rows->execute($filter_values);
            } else {
                $where_values = json_decode($selector['request_values'], true);
                $where_values = stringToSession($where_values);
                $d_rows->execute(array_merge($where_values, $filter_values));
            }
        } catch (PDOException $e) {
            if ($filter_sql === '') {
                throw $e;
            }
            // filter on a column shown but not of the table (column of a join): the module can't be filtered on it
            labo_log('database', 'Module could not be filtered.', array('generator' => (int) $selector['id'], 'column' => $labo_content_filter['column'], 'error' => $e->getMessage()));
            exit('ko-request_not_valid (content filter)');
        }
        $rows = labo_decrypt_rows($d_rows->fetchAll(PDO::FETCH_ASSOC));
        // fields hidden from the user (modules/inc/field_access.php), before a filter on an encrypted column
        $rows = labo_field_access_mask($db, $selector['table_name'], $rows, $selector['display'], !empty($labo_content_filter) ? $labo_content_filter : null);
        if ($filter_enc !== null) {
            $rows = labo_enc_filter_rows($rows, $filter_enc, $labo_content_filter['value']);
        }
        
        /*
        echo 'ok-';
        echo $request;
        var_dump($rows);
        var_dump($d_rows->errorInfo());
        */
    }

    // define global div to gather all elements
    $content .= '<wrapper role="' . $selector['user_type'] . '" content="' . $selector['id'] . '">';

    $content .= '<style>';
    // add css
    if ($selector['css_include'] != null &&
        $selector['css_include'] != '') {
        $content .= generatorIncludeContent($selector['css_include'], 'css', true);

        // run (if existing) plugin "include_css"
        $plugins = getPluginsRepositories('include_css.php');
        if (is_countable($plugins)) {
            foreach($plugins as $p) {
                $content .= "\n";
                include '../plugins/' . $p . '/include_css.php';
            }
        }
    }
    $content .= '</style>';

    // create content
    $content .= $selector['container_start'];

    // add title
    $content .= '<h1' . labo_text_attr($selector['title']) . '>' . labo_text($selector['title']) . '</h1>';

    // add first line filter
    if ($selector['can_filter'] == 1 && is_countable($rows) && count($rows) > 3 ) {
        $filter_type = 'standard';
        $content .= addFilter($selector['display'], $filter_type);
    }
    
    // install plugin form or define format
    if (strpos($selector['table_name'], 'plugin') !== false) {
        if (is_file('../plugins/' . $selector['form'])) {
            include '../plugins/' . $selector['form'];
        }
    }

    // add if required counter rows
    if (isset($selector['counter_rows']) && $selector['counter_rows'] === 1) {
        $content .= '<div id="counter_rows" class="horizontal';
        if ($selector['form'] == 'table') {
            $content .= ' counter_table';
        }
        $content .= '" >Nombre d\'entrées&nbsp;:<totaliser totalrows>' . count($rows) . '</totaliser></div>';
    }

    if (strpos($selector['form'], '|') !== false) {
        // explode form to get basis form
        $exploded_form = explode('|', $selector['form']);
        $selector['form'] = $exploded_form[0];
        $selector['form_complement'] = $exploded_form['1'];
        // exploded (if required) form_complement
        if (strpos($exploded_form[1], '§') !== false) {
            $selector['form_complement'] = explode('§', $exploded_form['1']);
        }
    }

    // variable content loop is set to allow tab system to create a loop over the content
    $content_loop = 1;
    $tabs = false;
    $title_tab = false;
    if (isset($selector['form_complement']) && is_array($selector['form_complement']) && $selector['form_complement'][0] == 'headertabs' && isset($selector['form_complement'][1])) {

        // manage rows content to loop over form_complement[1];
        $tabs = true;
        $reordered_rows = [];
        $header_tabs = [];

        $multi_column_tab_column = false;
        $tab_column = [$selector['form_complement'][1]];
        if (strpos($selector['form_complement'][1], '{"') !== false) {
            $tab_column = json_decode($selector['form_complement'][1], true);
            if (isset($tab_column['multi_column_tab'])) {
                $multi_column_tab_column = true;
            }
        }
        $counter = 0;
        if (isset($tab_column['title_tab_on'])) { 
            $title_tab = [];
        }
        foreach($rows as $r) {
            $key;
            if ($multi_column_tab_column) {
                $key = '';
                foreach($tab_column['multi_column_tab'] as $mt) {
                    if (strlen($key) > 0 ) { $key .= '_'; }
                    $key .= $r[$mt];
                }
            } else {
                $key = $r[$tab_column[0]];
            }

            if (!isset($reordered_rows[$key])) {
                $reordered_rows[$key] = [];
                $header_tabs[$counter] = [];
                $header_tabs[$counter]['key'] = $key;
                $header_tabs[$counter]['txts'] = [];
                if (isset($tab_column['header_content'])) {
                    $header_tabs[$counter]['header_row'] = [];
                    foreach($tab_column['header_content'] as $idx => $t) {
                        if (strpos($t, '-->') !== false) {
                            $header_val = substr($t, 3);
                        } else {
                            $header_val = $r[$t];
                        }
                        $header_tabs[$counter]['header_row'][$idx] = $header_val;
                        $header_tabs[$counter]['txts'][] = $header_val;
                    }
                } else {
                    $header_tabs[$counter]['txts'] = [$r[$selector['form_complement'][1]]];
                }
                $counter++;
            }
            $reordered_rows[$key][] = $r;
            if ($title_tab !== false) {
                $title_tab[$key] = $r[$tab_column['title_tab_on']];
            }
        }

        // then: loop to create tabs
        $content .= '<headertabs>';
        $first_active = true;
        foreach ($header_tabs as $v) {
            $texts = '';
            $content .= '<headertab ';
            if ($first_active) {
                $content .= 'active ';
                $first_active = false;
            }
            $content .= 'key="' . $v['key'] . '" >';
            foreach($v['txts'] as $tab_txt) {
                $texts .= $tab_txt;
            }
            /*
            */
            $content .= $texts . '</headertab>';
        }
        $content .= '</headertabs>';

        /*
        echo 'ok-<pre>';
        // 
        var_dump($header_tabs);
        exit();
        */
        // start tab container loop
        $content_loop = count($header_tabs);
    }

    if ($content_loop > 0) {
        for ($i_content_loop = 0; $i_content_loop < $content_loop; $i_content_loop++) {
            $content_container_class = '';
            $content_container_attribute = '';
            
            if ($tabs) {
                $rows = $reordered_rows[$header_tabs[$i_content_loop]['key']];
                $content_container_class = $i_content_loop > 0 ? ' hidden' : '';
                $content_container_attribute = 'key="' . $header_tabs[$i_content_loop]['key'] . '" ';
                if (isset($header_tabs[$i_content_loop]['header_row'])) {
                    $content_container_attribute .= 'data-tab-header-row="' . htmlspecialchars(json_encode($header_tabs[$i_content_loop]['header_row'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') . '" ';
                }
            }
            
            if ($title_tab !== false) {
                $content .= '<h2 id="table_title_' . $header_tabs[$i_content_loop]['key'] . '" class="' . $content_container_class . '" >' . $title_tab[$header_tabs[$i_content_loop]['key']] . '</h2>';
            }

            $display_mode = $selector['form'];
            if ($content_container) {
                // create container indicating type of display
                $content .= '<contentcontainer class="' . $selector['form'] . $content_container_class . '" ' . $content_container_attribute . '>';
                if ($selector['form'] == 'table') {
                    $content .= '<div>';
                }
            }

            $display_content = true;

            $plugins = getPluginsRepositories('define_table_content.php');
            if (is_countable($plugins)) {
                foreach($plugins as $p) {
                    include '../plugins/' . $p . '/define_table_content.php';
                }
            }

            if ($display_content && $selector['form'] == 'table' && $selector['display'] != null && $selector['display'] != '') {
                $content .= '<headerrow>';


                // loop to create header
                $header_cells = json_decode($selector['display'], true);
                // columns shown on a phone (attribute phone, copied to the cells of the rows by js/script.js labPhoneRow)
                $phone_columns = labo_phone_columns($header_cells);
                foreach ($header_cells as $hc) {
                    $phone_attr = isset($hc['column_name']) && in_array($hc['column_name'], $phone_columns, true) ? ' phone' : '';
                    if ($hc['input']['type'] != 'hidden') {                   
                        if (isset($hc['input']) && isset($hc['label'])) {
                            if ($hc['input']['type'] == 'db_checkboxes') {
                                // in this case, we have to make one column for each checkbox... I write that here, it's maybe not the good choice...
                                // get all values defined by input
                                /*
                                "table":"roles","where":"level <= :level","order":"level ASC","values_on":"role_short_name","text_on":"role_name","request_values":{"level":"SESSION=>roles|max_level"}
                                */
                                $dbc_req = 'SELECT * FROM ' . $hc['input']['table'];
                                $dbc_req .= isset($hc['input']['where']) ?  ' WHERE ' . $hc['input']['where'] : '';
                                $dbc_req .= isset($hc['input']['order']) ? ' ORDER BY ' . $hc['input']['order'] : '';
                                $d_header_cb = $db->prepare($dbc_req);
                                if (isset($hc['input']['request_values'])) {
                                    $d_header_cb->execute(stringToSession($hc['input']['request_values']));
                                } else {
                                    $d_header_cb->execute();
                                }

                                $header_cb = labo_decrypt_rows($d_header_cb->fetchAll(PDO::FETCH_ASSOC));
                                if (is_countable($header_cb) && count($header_cb) > 0 && isset($hc['input']['text_on'])) {
                                    foreach ($header_cb as $c) {
                                        $content .= '<div class="checkbox_header"' . $phone_attr . ' name="' . $hc['column_name'] . '" ';
                                        // texts of the db, translated when saved by lang_text / closed json @langs (labo_text)
                                        if (isset($hc['input']['title_on']) && isset($c[$hc['input']['title_on']]) && $c[$hc['input']['title_on']] != '') {
                                            $content .= 'title="' . htmlspecialchars(labo_text($c[$hc['input']['title_on']]), ENT_QUOTES) . '"' . labo_text_attr($c[$hc['input']['title_on']], 'title') . ' ';
                                        }
                                        $content .= labo_text_attr($c[$hc['input']['text_on']]) . '>' . labo_text($c[$hc['input']['text_on']]) . '</div>';
                                    }
                                }
                            } else {
                                $content .= '<div' . $phone_attr . '><span' . labo_text_attr($hc['label']) . '>';
                                $content .= labo_text($hc['label']) . '</span>';
                            }
                            if (isset($hc['header'])) {
                                $content .= '<div class="vertical" >';
                                // first complete_all element
                                if (isset($hc['header']['complete_all'])) {
                                    $header_input = $hc;
                                    if (isset($hc['header']['ca_attributes'])) {
                                        $header_input['input']['attributes'] = $hc['header']['ca_attributes'];
                                    }
                                    $content .= createInput($header_input, null, $selector['table_name'], 'complete_all_' . $hc['header']['complete_all'], 1, 1);
                                }
                                // then "total" elements
                                if (isset($hc['header']['total_from_column_name'])) {
                                    $content .= '<div class="horizontal">' . (isset($hc['header']['tfcn_title']) ? $hc['header']['tfcn_title'] : '') . '<totaliser totalfromcolumn column="' . $hc['header']['total_from_column_name'] . '" where="' . $hc['header']['tfcn_where']  . '" ></totaliser></div>';
                                }
                                if ($hc['input']['type'] != 'db_checkboxes') {
                                    $content .= '</div>';
                                }
                            }
                             if ($hc['input']['type'] != 'db_checkboxes') {
                                 $content .= '</div>' ;
                            }
                        }
                    }
                }
                if ($selector['can_edit'] === 1) {
                    $content .= '<headerrowhidder style="color:transparent;">Pour voir</headerrowhidder>';
                }
                $content .= '</headerrow>'; 
            }

            if ($display_content) {
                // stop parsing content if no content ;)
                if (!is_countable($rows) || count($rows) == 0 ) {
                    if ($selector['in_case_of_null'] != '' && $selector['in_case_of_null'] != null) {
                        $content .= $selector['in_case_of_null'];
                    } else {
                        $content .= '<h3 data-i18n="content.no_data">' . labo_t('content.no_data') . '</h3>';
                    }
                } else {
                    // if format exists and if rows exists => create formulars
                    if ($rows && $selector['display'] != null && $selector['display'] != '') {
                        foreach($rows as $row) {
                            if (!isset($row['id'])) {
                                $content .= 'csf-1265-'.json_encode($row);
                            } else {
                                $content .= defineRowContent($row, $generator_index, $selector, $edit, $edit_by_row, $add, $delete, $refresh);
                            }
                        }
                    }
                }
            }

            // close container based on "form" content
            if ($content_container) {
                if ($selector['form'] == 'table') {
                    $content .= '</div>';
                }
                $content .= '</contentcontainer>';
            }
        }
    } else {
        if ($selector['in_case_of_null'] != '' && $selector['in_case_of_null'] != null) {
            $content .= $selector['in_case_of_null'];
        } else {
            $content .= '<h3 data-i18n="content.no_data">' . labo_t('content.no_data') . '</h3>';
        }
    }    
        
    /* 
    if ($_SESSION['user']['id'] == 1)
    {
        echo 'ok-<p>Constructor Swap Functions => editing tools</p><pre>';
        echo 'edit: ' . $edit;
        echo 'edit_by_row: ' . $edit_by_row;
        echo 'add: ' . $add;
        echo 'delete: ' . $delete;
        echo 'refresh: ' . $refresh;
        // exit();
    }
    */

    if ($global_editing_tools) {
        // open global editing tools
        $content .= '<editingtools class="global">';

        // run (if existing) plugin "editing_tools"
        $plugins = getPluginsRepositories('editing_tools.php');
        if (is_countable($plugins)) {
            foreach($plugins as $p) {
                include '../plugins/' . $p . '/editing_tools.php';
            }
        }

        if ($edit && is_countable($rows) && count($rows) > 2) {
            $content .= '<save all not id="save_all" index="' . $generator_index . '" function="saveAll" ></save>';
        }
        /*
            echo '<pre>';
            var_dump($rows[0]);
            echo '</pre>';
        */
        // add "add" button
        if ($add) {
            $content .= '<add row function="addRow" id="add_row_' . $selector['table_name'] . '" index="' . $generator_index . '" ></add>';
        }

        // close global editing tools
        $content .= '</editingtools>';
    }

    // close container
    $content .= $selector['container_end'];

    // add js at the end of the content: not run by innerHTML (type), js/script.js runGeneratorScripts() runs it once displayed
    $js_include = isset($selector['js_include']) ? generatorIncludeContent($selector['js_include'], 'js') : '';
    if (trim($js_include) !== '') {
        $content .= '<script type="text/labo-generator" data-generator="' . $selector['id'] . '">';
        $content .= str_ireplace('</script', '<\/script', $js_include);
        $content .= '</script>';
    }

    // close general container
    $content .= '</wrapper>';

    return;
} 

function defineRowContent ($row, $generator_index, $selector, $edit, $edit_by_row, $add, $delete, $refresh) {
    global $to_be_highlighted, $highlight_check;
    /*
    echo 'ok-';
    var_dump($row);
    exit();
    */
    $id_row  = $row['id'];

    $format = json_decode($selector['display'], true);

    // manage "can_be_edited" system
    $tab_can_be_edited = false;
    if (isset($row['what_can_be_edited']) && $row['what_can_be_edited'] != null && $row['what_can_be_edited'] != '') {
        // echo $row['tab_can_be_edited'];
        $tab_can_be_edited = json_decode($row['what_can_be_edited'], true);
    }

    $row_content = '<row id="row_' . $id_row . '" ';
    $row_content .= $delete === 1 && $row['logical_delete'] === 1 ? 'logical_deleted ' : '';
    $row_content .= 'class="';
    /*
    echo 'ok-';
    var_dump ($to_be_highlighted);
    var_dump($row);
    var_dump($highlight_check);
    exit();
    */
    if ($to_be_highlighted && in_array($row[$highlight_check], $to_be_highlighted)) {
        $row_content .= 'highlighted ';
    }
    if ($selector['form'] == 'column') {
        $row_content .= 'column" ><div class="column">';
    } else if ($selector['form'] == 'row') {
        $row_content .= 'row" ><div class="row">';
    } else {
        $row_content .= '" >';
    }
    
    foreach($format as $format_key => $format_value) {
        if (isset($format_value['formatting'])) {
            $row_content .= addFormat($format_value['formatting'], $selector['form']);
        } else if (isset($format_value['group'])) {
            switch ($format_value['group']) {
                case 'start' :
                    $row_content .= '<div class="cells_groups';
                    if (isset($format_value['group_type'])) {
                        $row_content .= ' ' . $format_value['group_type'] . '" >';
                    }
                    break;
                case 'end' :
                    $row_content .= '</div>';
                    break;
            }
        } else {
            // a field of the display that is not a column of the row (added by mistake): shown empty, no PHP warning
            $input_value = isset($format_value['column_name']) && array_key_exists($format_value['column_name'], $row) ? $row[$format_value['column_name']] : null;
            /*
            echo 'ok-' . $format_value['column_name'];
            var_dump($row);
            exit();
            */
            // maybe input use other elements from row
            if (isset($format_value['input']['request_values'])) {
                $new_f_v_t = [];
                $check_null_exists = false;
                foreach ($format_value['input']['request_values'] as $fv_k => $fv_v) {
                    if (strpos($fv_v, 'SESSION=>') !== false || strpos($fv_v, 'ROLE=>') === 0 || $fv_v === 'VIEW_DATE=>' || $fv_v === 'VIEW_DATE_ALL=>') {
                        $new_f_v_t[$fv_k] = $fv_v;
                    } else {
                        $new_f_v_t[$fv_k] = $row[$fv_v];
                    }
                }
                
                $format_value['input']['request_values'] = $new_f_v_t;
                if (
                    isset($format_value['input']['check_null_exists']) && 
                    (
                        $row[$format_value['input']['check_null_exists']] == ''  ||
                        $row[$format_value['input']['check_null_exists']] == null
                    ) &&
                    isset($format_value['input']['input_in_case_of_null'])) {
                    $format_value['input'] = $format_value['input']['input_in_case_of_null'];
                }
            }

            $can_be_edited = true;
            if ($tab_can_be_edited && !in_array($format_value['column_name'], $tab_can_be_edited)) {
                $can_be_edited = false;
            }

            $extra_condition = false;
            if (isset($format_value['container']) && isset($format_value['container']['class_on_condition']) && isset($format_value['container']['class_on_condition']['conditions_on'])) {
                $extra_condition = $row[$format_value['container']['class_on_condition']['conditions_on']];
            }

            if (isset($format_value['column_name']) && isset($row['__labo_fields'][$format_value['column_name']])) {
                $format_value['field_key'] = $row['__labo_fields'][$format_value['column_name']];
            }
            $row_content .= createInput($format_value, $input_value, $selector['table_name'], $id_row, $edit, $can_be_edited, $extra_condition);
        }
    }

    if ($selector['form'] == 'column' || $selector['form'] == 'row') {
        $row_content .= '</div>';
    }

    // open editing tools
    $row_content .= '<editingtools>';
    if ($selector['form'] == 'table') {
        $row_content .= '<div class="one_line">';
    }

    if ($edit_by_row) {
        $row_content .= '<editrow id="edit_row_' . $id_row . '" row="' . $id_row . '" index="' . $generator_index . '" function="editRow" ></editrow>';
    }

    if ($refresh) {
        $row_content .= '<refresh id="refresh_' . $id_row . '" row="' . $id_row . '" index="' . $generator_index . '" function="refreshRow" ></refresh>';
    }

    if ($edit) {
        $row_content .= '<save not id="save_row_' . $id_row . '" row="' . $id_row . '" index="' . $generator_index . '" function="saveRow" ></save>';
    }
    if ($delete !== 0 && $row['can_not_be_deleted'] !== 1) {
        $row_content .= '<remove id="delete_row_' . $id_row . '" row="' . $id_row . '" index="' . $generator_index . '" function="deleteRow" ></remove>';
    }
    if ($delete === 1 && isset($row['logical_delete']) && $row['logical_delete'] === 1) {
        $row_content .= '<restore id="delete_row_' . $id_row . '" row="' . $id_row . '" index="' . $generator_index . '" function="restoreRow" ></restore>';
    }

    // close editing tools
    if ($selector['form'] == 'table') {
        $row_content .= '</div>';
    }
    $row_content .= '</editingtools>';

    $row_content .= '</row>';
    return $row_content;
}

function defineEmptyRow ($generator_index, $generator_content = false)
{
    global $content, $db, $display_mode;

    if (!$generator_content) {
        // first get content selector
        // one name per placeholder: native prepares (connect_db.php) refuse a name used twice (SQLSTATE HY093)
        $d_selector = $db->prepare('SELECT * FROM generator WHERE id = :id OR text_id = :text_id');
        $d_selector->execute(array('id' => $generator_index, 'text_id' => $generator_index));
        $selector = labo_selector_for_roles($d_selector->fetch(PDO::FETCH_ASSOC));
        $d_selector->closeCursor();

        // check hability
        if (labo_page_mode()) {
            // page_with_modules: rights of the user for this module (module_permissions)
            $selector = labo_apply_module_rights($selector);
        }
        if ($selector === null ||
            (!labo_page_mode() && !in_array($selector['user_type'], $_SESSION['display_roles'])) ||
            $selector['can_edit'] !== 1 ||
            $selector['can_add'] !== 1
        ) {
            exit('ko-not_authorised (defineEmptyRow - csfunc)');
        }

    } else {
        $selector = $generator_content;
        $generator_index = $selector['id'];
    }

    $format = false;
    if ($selector['display'] != null && $selector['display'] != '') {
        $format = json_decode($selector['display'], true);
        
        $display_mode = $selector['form'];

        // module filtered on a row (page opened by the search of the top bar, js/script.js labSearchFilters): the new row
        // gets the value of the filter (e.g. the child of the page), a column the module shows (labo_content_filter_column)
        $prefill = isset($_POST['prefill']) && is_string($_POST['prefill']) ? json_decode($_POST['prefill'], true) : null;
        $prefill_column = is_array($prefill) && count($prefill) === 2 && isset($prefill[1]) && is_scalar($prefill[1]) && ($prefill[0] ?? null) !== 'id'
            ? labo_content_filter_column($format, $prefill[0] ?? null) : null;

        $id_row  = 'new_row_' . intval(microtime(true) * 1000);
        $content .= '<row id="row_' . $id_row . '"';
        if ($selector['form'] == 'column') {
            $content .= ' class="column" ><div class="column">';
        } else if ($selector['form'] == 'row') {
            $content .= ' class="row" ><div class="row">';
        } else {
            $content .= '>';
        }
        
        foreach($format as $format_key => $format_value) {
             if (isset($format_value['formatting'])) {
                    $content .= addFormat($format_value['formatting'], $selector['form']);
                } else if (isset($format_value['group'])) {
                    switch ($format_value['group']) {
                        case 'start' :
                            $content .= '<div class="cells_groups';
                            if (isset($format_value['group_type'])) {
                                $content .= ' ' . $format_value['group_type'] . '" >';
                            }
                            break;
                        case 'end' :
                            $content .= '</div>';
                            break;
                    }
                } else {
                    $input_value = $prefill_column !== null && isset($format_value['column_name']) && $format_value['column_name'] === $prefill_column ? (string) $prefill[1] : '';

                    // maybe input use other elements from row
                    if (isset($format_value['input']['request_values'])) {
                        $new_f_v_t = [];
                        $check_null_exists = false;
                        foreach ($format_value['input']['request_values'] as $fv_k => $fv_v) {
                            if (strpos($fv_v, 'SESSION=>') !== false || strpos($fv_v, 'ROLE=>') === 0 || $fv_v === 'VIEW_DATE=>' || $fv_v === 'VIEW_DATE_ALL=>') {
                                $new_f_v_t[$fv_k] = $fv_v;
                            } else {
                                $new_f_v_t[$fv_k] = null;
                            }
                        }
                        
                        $format_value['input']['request_values'] = $new_f_v_t;
                        if (
                            isset($format_value['input']['check_null_exists']) &&
                            isset($format_value['input']['input_in_case_of_null'])) {
                            $format_value['input'] = $format_value['input']['input_in_case_of_null'];
                        }
                    }

                    $extra_condition = false;
                    if (isset($format_value['container']) && isset($format_value['container']['class_on_condition']) && isset($format_value['container']['class_on_condition']['conditions_on'])) {
                        // no field created
                        if (isset($format_value['container']['class_on_condition']['class_for_new_row'])) {
                            $format_value['container']['class'] = $format_value['container']['class_on_condition']['class_for_new_row'];
                            unset($format_value['container']['class_on_condition']);
                        } else {
                            $extra_condition = null;
                        }
                    }

                    // "editable_on_new": a disabled field can be filled on a new row (saved once, save_row.php)
                    if (!empty($format_value['input']['editable_on_new'])) {
                        unset($format_value['input']['attributes']['disabled']);
                        unset($format_value['attribute']);
                    }
                    $content .= createInput($format_value, $input_value, $selector['table_name'], $id_row, true, true, $extra_condition);
                }
        }

        if ($selector['form'] == 'column' || $selector['form'] == 'row') {
            $content .= '</div>';
        }

        // open editing tools
        $content .= '<editingtools>';

        $content .= '<save not id="save_row_' . $id_row . '" row="' . $id_row . '" index="' . $generator_index . '" function="saveRow" ></save>';
        
        // close editing tools
        $content .= '</editingtools>';
             
        $content .= '</row>';
    }
}

function deleteRow ($table, $row) {
    global $db, $authorisation;

    // security checks are done before
    if (!$authorisation) {
        exit('ko-not_authorised (csf_deleteRow)');
    }    

    // check plugins
     // run (if existing) plugin "delete_row.php"
    $plugins = getPluginsRepositories('delete_row.php');
    if (is_countable($plugins)) {
        foreach($plugins as $p) {
            include '../plugins/' . $p . '/delete_row.php';
        }
    }

    switch ($authorisation['can_delete']) {
        case 1:
            // physical delete
            // with its audit line (inc/audit_functions.php)
            if (labo_audit_write($db, 'DELETE FROM ' . $table . ' WHERE id = :id', array('id' => $row), 'delete', labo_audit_delete_context($table, $row))) {
                if (!isset($return_string)) {$return_string ='ok-row_deleted'; }
            } else {
                exit('ko-fail_deleting_in_db');
            }
            break;
        case 2:
            // logical delete
            if (labo_audit_write($db, 'UPDATE ' . $table . ' SET logical_delete = 1 WHERE id = :id', array('id' => $row), 'delete', labo_audit_delete_context($table, $row, array('logical_delete')))) {
                  if (!isset($return_string)) {$return_string ='ok-row_logical_deleted'; }
            } else {
                exit('ko-fail_logical_deleting_in_db');
            }
            break;
        default :
            exit ('ko-not_authorised (csf_deleteRow-default)');
    }
    return $return_string;
}

// audit line of a delete / restore: module found by delete_row.php / restore_row.php ($scope_generator)
function labo_audit_delete_context ($table, $row, $columns = array()) {
    global $scope_generator;
    $context = labo_audit_module_context(isset($scope_generator) ? $scope_generator : null, $row);
    $context['table'] = $table;
    $context['columns'] = $columns;
    return $context;
}

function restoreRow ($table, $row) {
    global $db, $authorisation;

    // security checks are done before
    if (!$authorisation) {
        exit('ko-not_authorised (csf_restoreRow)');
    }    

    // restore row is only on logical delete
    if (labo_audit_write($db, 'UPDATE ' . $table . ' SET logical_delete = 0 WHERE id = :id', array('id' => $row), 'restore', labo_audit_delete_context($table, $row, array('logical_delete')))) {
        exit('ok-row_logical_restored');
    } else {
        exit('ko-fail_logical_restoring_in_db');
    }
}