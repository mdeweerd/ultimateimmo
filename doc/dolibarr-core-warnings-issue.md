# Draft issue for Dolibarr/dolibarr: PHP warnings on undefined
# array keys under the built-in server and the forced user

Proposed title: "PHP 8 warnings: undefined array keys read in
main.inc.php and core/login/functions_forceuser.php"

## Environment

Dolibarr 20.0.4 and 24.0.4, PHP 8, served by the PHP built-in web
server (`php -S`), instance configured with a forced user
(`$dolibarr_auto_user` in `conf.php`).

## Observed

PHP 8 emits a warning when a script reads an array key that is not
defined. Three core reads hit that case in this environment:

1. `htdocs/main.inc.php` reads `$_SERVER["QUERY_STRING"]` without a
   guard at line 2354 of 24.0.4 and line 2331 of 20.0.4 (the print
   link of the top right menu). The PHP built-in server does not
   define `QUERY_STRING` when the request carries no query string.
   The same file already guards the variable with `!empty()` at line
   343 of both versions.
   - 24.0.4: https://github.com/Dolibarr/dolibarr/blob/24.0.4/htdocs/main.inc.php#L2354
   - 20.0.4: https://github.com/Dolibarr/dolibarr/blob/20.0.4/htdocs/main.inc.php#L2331
2. `htdocs/main.inc.php` reads `$_SERVER["SERVER_ADMIN"]` without a
   guard at line 3885 of 20.0.4 (the anonymous ping block). The PHP
   built-in server does not define `SERVER_ADMIN`. The block no
   longer exists in 24.0.4.
   - 20.0.4: https://github.com/Dolibarr/dolibarr/blob/20.0.4/htdocs/main.inc.php#L3885
3. `htdocs/core/login/functions_forceuser.php` reads
   `$_SESSION["dol_loginmesg"]` without a guard at line 47 of
   20.0.4, 24.0.4 and the develop branch
   (check_user_password_forceuser). The session key is not defined
   on a fresh session.
   - 24.0.4: https://github.com/Dolibarr/dolibarr/blob/24.0.4/htdocs/core/login/functions_forceuser.php#L47
   - 20.0.4: https://github.com/Dolibarr/dolibarr/blob/20.0.4/htdocs/core/login/functions_forceuser.php#L47

## Status on the develop branch

At commit 72783f8c345007691b3c551321bcdda6404518bc, the
`QUERY_STRING` read still carries no guard at
https://github.com/Dolibarr/dolibarr/blob/72783f8c345007691b3c551321bcdda6404518bc/htdocs/main.inc.php#L2514
and the `dol_loginmesg` read still carries no guard at
https://github.com/Dolibarr/dolibarr/blob/72783f8c345007691b3c551321bcdda6404518bc/htdocs/core/login/functions_forceuser.php#L47 ;
the `SERVER_ADMIN` block no longer exists.

## Suggested fix

Guard the three reads:

```php
$qs = dol_escape_htmltag($_SERVER["QUERY_STRING"] ?? '');
```

```php
if (($_SERVER["SERVER_ADMIN"] ?? '') == 'doliwamp@localhost') {
```

(20.0.4 only, the block no longer exists later)

```php
if (!empty($_SESSION["dol_loginmesg"])) {
```
