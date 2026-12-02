<?php
/**
 * Plugin Name: Digital Member Card
 * Plugin URI: https://github.com/skakmat02/member-area-card-slims
 * Description: This plugin show digital card in member area. Modified form plugin Membercard OPAC Drajat Hasan
 * Version: 1.0.0
 * Author: Agus Setyawan
 * Compatible with: SLiMS 9.5.1
 */

use SLiMS\Plugins;
$plugins = Plugins::getInstance();


$plugins->registerMenu('opac', 'member', __DIR__ . '/pages/member.inc.php');
$plugins->registerMenu('opac', 'member_card', __DIR__ . '/pages/member_card.inc.php');
$plugins->registerMenu('bibliography', 'Usul Buku', __DIR__ . '/pages/usulan_buku_list.php');
