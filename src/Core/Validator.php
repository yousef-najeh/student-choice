<?php

namespace App\Core;

/**
 * Validates request input against Laravel-style rule lists and returns only
 * the validated fields, so the frontend sees the same 422 error messages as
 * before.
 *
 *   Validator::validate($request->all(), [
 *       'email' => ['required', 'email', 'max:255', 'unique:users,email'],
 *       'ids'   => ['sometimes', 'array'],
 *       'ids.*' => ['integer', 'exists:fields_of_study,id'],
 *   ]);
 *
 * Supported rules: required, sometimes, nullable, string, email, numeric,
 * integer, array, image, confirmed, min:N, max:N (characters, value, items or
 * kilobytes depending on the field), in:a,b,c, exists:table,column,
 * unique:table,column[,ignoreId], and closures fn($attribute, $value, $data)
 * that return an error message or null.
 *
 * A field's first failing rule is reported; the remaining rules are skipped.
 */
final class Validator
{
    private const IMAGE_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP];

    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        $validated = [];

        foreach ($rules as $attribute => $attributeRules) {
            if (str_ends_with($attribute, '.*')) {
                continue; // checked together with the parent array below
            }

            $present = array_key_exists($attribute, $data);
            if (! $present && in_array('sometimes', $attributeRules, true)) {
                continue;
            }

            $value = $data[$attribute] ?? null;
            $error = self::check($attribute, $value, $present, $attributeRules, $data);
            if ($error !== null) {
                $errors[$attribute][] = $error;

                continue;
            }

            $itemRules = $rules[$attribute . '.*'] ?? null;
            if ($itemRules !== null && is_array($value)) {
                foreach ($value as $index => $item) {
                    $itemError = self::check("$attribute.$index", $item, true, $itemRules, $data);
                    if ($itemError !== null) {
                        $errors["$attribute.$index"][] = $itemError;
                    }
                }
            }

            if ($present) {
                $validated[$attribute] = $value;
            }
        }

        if ($errors) {
            throw new ValidationException($errors);
        }

        return $validated;
    }

    private static function check(string $attribute, mixed $value, bool $present, array $rules, array $data): ?string
    {
        $label = str_replace('_', ' ', $attribute);

        if (in_array('required', $rules, true) && self::isEmpty($value)) {
            return "The $label field is required.";
        }

        // Optional fields that weren't sent, or were sent empty on purpose.
        if (! $present || ($value === null && in_array('nullable', $rules, true))) {
            return null;
        }

        $sizeType = match (true) {
            in_array('image', $rules, true) => 'file',
            in_array('array', $rules, true) => 'array',
            in_array('numeric', $rules, true), in_array('integer', $rules, true) => 'numeric',
            default => 'string',
        };

        foreach ($rules as $rule) {
            if ($rule instanceof \Closure) {
                $error = $rule($attribute, $value, $data);
            } else {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $error = self::checkRule($name, $param, $label, $attribute, $value, $data, $sizeType);
            }

            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    private static function checkRule(string $name, ?string $param, string $label, string $attribute, mixed $value, array $data, string $sizeType): ?string
    {
        switch ($name) {
            case 'required':
            case 'sometimes':
            case 'nullable':
                return null;

            case 'string':
                return is_string($value) ? null : "The $label field must be a string.";

            case 'email':
                return is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                    ? null : "The $label field must be a valid email address.";

            case 'numeric':
                return is_numeric($value) ? null : "The $label field must be a number.";

            case 'integer':
                return filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "The $label field must be an integer.";

            case 'array':
                return is_array($value) ? null : "The $label field must be an array.";

            case 'confirmed':
                return ($data[$attribute . '_confirmation'] ?? null) === $value
                    ? null : "The $label field confirmation does not match.";

            case 'in':
                return is_scalar($value) && in_array((string) $value, explode(',', $param), true)
                    ? null : "The selected $label is invalid.";

            case 'min':
            case 'max':
                $size = self::size($value, $sizeType);
                $failed = $name === 'min' ? $size < (float) $param : $size > (float) $param;
                if (! $failed) {
                    return null;
                }
                $bound = $name === 'min' ? "must be at least $param" : "must not be greater than $param";

                return match ($sizeType) {
                    'file' => "The $label field $bound kilobytes.",
                    'array' => $name === 'min' ? "The $label field must have at least $param items." : "The $label field must not have more than $param items.",
                    'numeric' => "The $label field $bound.",
                    default => "The $label field $bound characters.",
                };

            case 'exists':
                [$table, $column] = explode(',', $param);
                $found = is_scalar($value) && DB::value("SELECT COUNT(*) FROM `$table` WHERE `$column` = ?", [$value]) > 0;

                return $found ? null : "The selected $label is invalid.";

            case 'unique':
                $parts = explode(',', $param);
                [$table, $column] = $parts;
                $sql = "SELECT COUNT(*) FROM `$table` WHERE `$column` = ?";
                $params = [$value];
                if (isset($parts[2]) && $parts[2] !== '') {
                    $sql .= ' AND `id` <> ?';
                    $params[] = (int) $parts[2];
                }
                $taken = is_scalar($value) && DB::value($sql, $params) > 0;

                return $taken ? "The $label has already been taken." : null;

            case 'image':
                if (! is_array($value) || ($value['error'] ?? null) !== UPLOAD_ERR_OK || ! is_uploaded_file($value['tmp_name'] ?? '')) {
                    return "The $label failed to upload.";
                }
                $info = @getimagesize($value['tmp_name']);

                return $info !== false && in_array($info[2], self::IMAGE_TYPES, true)
                    ? null : "The $label field must be an image.";
        }

        throw new \LogicException("Unknown validation rule: $name");
    }

    private static function size(mixed $value, string $type): float
    {
        return match ($type) {
            'file' => ($value['size'] ?? 0) / 1024,
            'array' => is_array($value) ? count($value) : 0,
            'numeric' => is_numeric($value) ? (float) $value : 0,
            default => is_scalar($value) ? mb_strlen((string) $value) : 0,
        };
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null
            || (is_string($value) && trim($value) === '')
            || $value === []
            || (is_array($value) && ($value['error'] ?? null) === UPLOAD_ERR_NO_FILE);
    }
}
