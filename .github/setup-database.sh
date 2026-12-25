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
MYISAM=$2

if [ "$DB" == "postgres" ]
then
	psql -c "ALTER SYSTEM SET fsync = off;" -U postgres
	psql -c "ALTER SYSTEM SET full_page_writes = off;" -U postgres
	psql -c "ALTER SYSTEM SET synchronous_commit = off;" -U postgres
	psql -c "SELECT pg_reload_conf();" -U postgres
	psql -c 'DROP DATABASE IF EXISTS phpbb_tests;' -U postgres
	psql -c 'create database phpbb_tests;' -U postgres
	psql -c "ALTER DATABASE phpbb_tests SET statement_timeout = '60s';" -U postgres
	psql -c "ALTER DATABASE phpbb_tests SET lock_timeout = '30s';" -U postgres
fi

if [ "$DB" == "mssql" ]
then
	# SQL Server 2025+ hashes SQL logins with 100,000-iteration PBKDF2 (0x0300 prefix),
	# adding ~150-250ms per login handshake. Rehash 'sa' to SHA-512 (0x0200) via trace
	# flag 4671, and enable simple recovery + forced delayed durability for ephemeral CI runs.
	php -r '
		$pdo = new PDO("sqlsrv:Server=127.0.0.1;Database=master", "sa", "Pssw0rd_12");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$prefix = strtolower((string) $pdo->query("SELECT CONVERT(VARCHAR(6), password_hash, 1) FROM sys.sql_logins WHERE name = '\''sa'\''")->fetchColumn());
		if ($prefix === "0x0300")
		{
			$pdo->exec("DBCC TRACEON (4671, -1)");
			$pdo->exec("ALTER LOGIN [sa] WITH PASSWORD = N'\''Pssw0rd_12'\''");
		}
		$pdo->exec("ALTER DATABASE [phpbb_tests] SET RECOVERY SIMPLE");
		$pdo->exec("ALTER DATABASE [phpbb_tests] SET DELAYED_DURABILITY = FORCED");
	'
fi

if [ "$DB" == "mysql" ] || [ "$DB" == "mariadb" ]
then
	mysql -h 127.0.0.1 -u root -e 'SET GLOBAL innodb_flush_log_at_trx_commit = 0; SET GLOBAL sync_binlog = 0;'
fi

if [ "$MYISAM" == '1' ]
then
	mysql -h 127.0.0.1 -u root -e 'SET GLOBAL default_storage_engine=MyISAM;'
fi
