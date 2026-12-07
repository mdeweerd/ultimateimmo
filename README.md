# 
ULTIMATEIMMO FOR <a href="https://www.dolibarr.org">DOLIBARR ERP CRM</a>

## Status of this fork

This repository is a private fork of the Ultimateimmo module, based on
a code base from around 2021. It has evolved on its own since and is
not compatible with the Ultimateimmo version distributed on Dolistore:
features, database schema and updates differ, and the two versions
must not be mixed on one installation or one database.

This version comes with no support. It is maintained for internal
needs only, with no documentation, no guarantee, and no assistance
for installation, upgrade or migration. The Dolistore offering is a
separate product and does not cover this fork.

The module requires Dolibarr 20.0 or later and its static analysis
CI checks it against Dolibarr 24.0.4.

## Credits

The original Ultimateimmo module was published by ATOO.NET and Jeffinfo
SARL (https://www.atoo-net.com, https://www.jeffinfo.com/). Its current
maintained version is sold on Dolistore:
https://www.dolistore.com/product.php?id=3269&title=ultimateimmo-24-0-0&l=fr
This fork is derived from their work and is neither published nor
supported by them.

## Features
Dolibarr module for rental property management: buildings and units,
owners, leases, rent receipts and payments, costs and meters, loans,
amortization, and the related French rental tax outputs.

<!--
![Screenshot ultimateimmo](img/screenshot_ultimateimmo.png?raw=true "Ultimateimmo"){imgmd}
-->

### Translations

Translations can be define manually by editing files into directories [langs](langs). 

<!--
This module contains also a sample configuration for Transifex, under the hidden directory [.tx](.tx), so it is possible to manage translation using this service. 

For more informations, see the [translator's documentation](https://wiki.dolibarr.org/index.php/Translator_documentation).

There is a [Transifex project](https://transifex.com/projects/p/dolibarr-module-template) for this module.
-->


<!--

Install
-------

### From the ZIP file and GUI interface

- If you get the module in a zip file (like when downloading it from the market place [Dolistore](https://www.dolistore.com)), go into
menu ```Home - Setup - Modules - Deploy external module``` and upload the zip file.


Note: If this screen tell you there is no custom directory, check your setup is correct: 

- In your Dolibarr installation directory, edit the ```htdocs/conf/conf.php``` file and check that following lines are not commented:

    ```php
    //$dolibarr_main_url_root_alt ...
    //$dolibarr_main_document_root_alt ...
    ```

- Uncomment them if necessary (delete the leading ```//```) and assign a sensible value according to your Dolibarr installation

    For example :

    - UNIX:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = '/var/www/Dolibarr/htdocs/custom';
        ```

    - Windows:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = 'C:/My Web Sites/Dolibarr/htdocs/custom';
        ```
        
### From a GIT repository

- Clone the repository in ```$dolibarr_main_document_root_alt/ultimateimmo```

```sh
cd ....../custom
git clone git@github.com:gitlogin/ultimateimmo.git ultimateimmo
```

### <a name="final_steps"></a>Final steps

From your browser:

  - Log into Dolibarr as a super-administrator
  - Go to "Setup" -> "Modules"
  - You should now be able to find and enable the module



-->


Licenses
--------

### Main code

![GPLv3 logo](img/gplv3.png)

GPLv3 or (at your option) any later version.

See [COPYING](COPYING) for more information.

#### Documentation

All texts and readmes.

![GFDL logo](img/gfdl.png)
