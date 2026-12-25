#!/bin/bash
#
# This file is part of the phpBB Forum Software package.
#
# @copyright (c) phpBB Limited <https://www.phpbb.com>
# @license GNU General Public License, version 2 (GPL-2.0)
#
# For full copyright and license information, please see
# the docs/CREDITS.txt file.
#
set -e
set -x

DB=$1
PHP_VERSION=$2
NOTESTS=$3
RUN_FUNCTIONAL=${4:-1}

if [ "$NOTESTS" == '1' ]
then
	.github/setup-exiftool.sh
fi

if [ "$DB" == "mssql" ]
then
	# Enable unixODBC connection pooling before starting PHP-FPM so both functional
	# tests (PHP-FPM) and unit tests (PHP CLI) reuse pooled SQL Server connections.
	ODBCINST_INI=$(odbcinst -j 2>/dev/null | awk -F': *' '/DRIVERS/{print $2}')
	ODBCINST_INI=${ODBCINST_INI:-/etc/odbcinst.ini}
	if [ -f "$ODBCINST_INI" ]
	then
		sudo php -r '
			$sections = parse_ini_file($argv[1], true, INI_SCANNER_RAW) ?: [];
			$odbc = array_merge($sections["ODBC"] ?? [], ["Pooling" => "Yes"]);
			unset($sections["ODBC"]);
			$sections = array_merge(["ODBC" => $odbc], $sections);

			$out = [];
			foreach ($sections as $name => $entries)
			{
				if (stripos($name, "SQL Server") !== false)
				{
					$entries["CPTimeout"] = "120";
				}
				$out[] = "[$name]";
				foreach ($entries as $key => $value)
				{
					$out[] = "$key=$value";
				}
				$out[] = "";
			}

			file_put_contents($argv[1], implode("\n", $out));
		' "$ODBCINST_INI"
	fi
fi

if [ "$NOTESTS" != '1' ] && [ "$RUN_FUNCTIONAL" == '1' ]
then
	.github/setup-webserver.sh
fi

cd phpBB
php ../composer install --dev --no-interaction
if [[ "$PHP_VERSION" =~ ^nightly$ || "$PHP_VERSION" =~ ^8 ]]
then
	php ../composer remove phpunit/dbunit --dev --update-with-dependencies \
	&& php ../composer require symfony/yaml:^4.4 misantron/dbunit:5.2.1 phpunit/phpunit:^9.3 doctrine/instantiator:^1.4 --dev --update-with-all-dependencies --ignore-platform-reqs --no-security-blocking
fi
cd ..
