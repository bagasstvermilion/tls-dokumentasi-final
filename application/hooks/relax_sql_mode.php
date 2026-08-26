<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * MySQL 8 defaults to sql_mode with ONLY_FULL_GROUP_BY, which older
 * legacy queries in this app (written against MySQL 5.x/MariaDB defaults)
 * violate. Relax it per-connection instead of rewriting every query.
 */
function relax_sql_mode()
{
	$CI =& get_instance();

	if (isset($CI->db) && $CI->db->conn_id)
	{
		$CI->db->query("SET SESSION sql_mode = (SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''))");
	}
}
