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
	# Use simple recovery and forced delayed durability to avoid synchronous transaction log flushes in CI
	php -r '
		$pdo = new PDO("sqlsrv:Server=127.0.0.1;Database=master", "sa", "Pssw0rd_12");
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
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
	mysql -h 127.0.0.1 -u root -e 'SET GLOBAL storage_engine=MyISAM;'
fi
