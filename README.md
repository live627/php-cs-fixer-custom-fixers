# Live627 PHP-CS-Fixer Rules
A set of custom fixers for PHP-CS-Fixer 

## Installation

Since this package is not yet on Packagist, you need to add the repository to your `composer.json`:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/live627/php-cs-fixer-custom-fixers.git"
        }
    ],
    "minimum-stability": "dev",
    "prefer-stable": true,
    "require-dev": {
        "live627/php-cs-fixer-custom-fixers": "dev-main"
    }
}
```

Then install via Composer:

```bash
composer require --dev live627/php-cs-fixer-custom-fixers:dev-main
```

### Configuration

Add the custom fixers to your `.php-cs-fixer.dist.php` configuration file:

<!-- BEGIN AUTO-GENERATED USAGE -->

```php
<?php

$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__);

$config = new PhpCsFixer\Config();
return $config
    ->setFinder($finder)
    ->registerCustomFixers([
        new Live627\PhpCsFixer\CustomFixers\ArrayKeyExistsToIssetFixer(),
        new Live627\PhpCsFixer\CustomFixers\GlobalNativeNamespaceImportFixer(),
        new Live627\PhpCsFixer\CustomFixers\PhpdocTagContinuationIndentFixer(),
        new Live627\PhpCsFixer\CustomFixers\SnakeCaseIdentifiersFixer(),
        new Live627\PhpCsFixer\CustomFixers\TestMethodDocblockFixer(),
        new Live627\PhpCsFixer\CustomFixers\SectionCommentsFixer(),
    ])
    ->setRules([
        'Live627/array_key_exists_to_isset' => true,
        'Live627/global_native_namespace_import' => true,
        'Live627/phpdoc_tag_continuation_indent' => true,
        'Live627/snake_case_identifiers' => true,
        'Live627/test_method_docblock' => true,
        'SMF/section_comments' => true,
    ]);
```

<!-- END AUTO-GENERATED USAGE -->

Then run PHP-CS-Fixer:

```bash
vendor/bin/php-cs-fixer fix
```

## Development

Install the development dependencies before running the checks or generating documentation:

```bash
composer install
```

The available Composer scripts are:

- `composer lint` — check code formatting without changing files.
- `composer lint-fix` — apply code formatting fixes.

Run the PHPUnit test suite with:

```bash
vendor/bin/phpunit
```

Generate the fixer documentation and refresh the README's available-rules list with:

```bash
php docs.php
```

The documentation generator writes rule pages to `docs/rules/` and updates the auto-generated rules section in this README.

<!-- BEGIN AUTO-GENERATED RULES -->

## Available Rules

- [`Live627/array_key_exists_to_isset`](docs/rules/array-key-exists-to-isset.md) (`Live627\PhpCsFixer\CustomFixers\ArrayKeyExistsToIssetFixer`)
   - Replaces array_key_exists() with isset().

- [`Live627/global_native_namespace_import`](docs/rules/global-native-namespace-import.md) (`Live627\PhpCsFixer\CustomFixers\GlobalNativeNamespaceImportFixer`)
   - Fully qualifies references to PHP internal classes, interfaces, and traits and removes redundant import statements.

- [`Live627/phpdoc_tag_continuation_indent`](docs/rules/phpdoc-tag-continuation-indent.md) (`Live627\PhpCsFixer\CustomFixers\PhpdocTagContinuationIndentFixer`)
   - Continuation lines of PHPDoc tags must use the configured indentation.

- [`Live627/snake_case_identifiers`](docs/rules/snake-case-identifiers.md) (`Live627\PhpCsFixer\CustomFixers\SnakeCaseIdentifiersFixer`)
   - Converts camelCase identifiers to snake_case.

- [`Live627/test_method_docblock`](docs/rules/test-method-docblock.md) (`Live627\PhpCsFixer\CustomFixers\TestMethodDocblockFixer`)
   - Adds missing docblocks, summaries and `Expected:` sections to public test methods and aligns them with the method declaration.

- [`SMF/section_comments`](docs/rules/section-comments.md) (`Live627\PhpCsFixer\CustomFixers\SectionCommentsFixer`)
   - Inserts sectioning comments. This is meant to be used in combination with the `ordered_class_elements` rule.

<!-- END AUTO-GENERATED RULES -->

More documentation here...
