#!/bin/sh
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

if [ ! -f /tmp/.apt-updated ]
then
	sudo apt-get update -y --allow-releaseinfo-change
	touch /tmp/.apt-updated
fi

sudo apt-get install -y parallel libimage-exiftool-perl
