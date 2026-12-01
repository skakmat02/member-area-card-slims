<?php
/**
 *
 * Member Area/Information
 * Copyright (C) 2009  Arie Nugraha (dicarve@yahoo.com)
 * Patched by Hendro Wicaksono (hendrowicaksono@yahoo.com)
 * Patched by Waris Agung Widodo (ido.alit@gmail.com)
 * Modified My Card tabs by Agus Setyawan
 * 
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301  USA
 *
 */

use SLiMS\DB;

// be sure that this file not accessed directly
if (!defined('INDEX_AUTH')) {
    die("can not access this file directly");
} elseif (INDEX_AUTH != 1) {
    die("can not access this file directly");
}

if ($sysconf['baseurl'] != '') {
    $_host = $sysconf['baseurl'];
    header("Access-Control-Allow-Origin: $_host", FALSE);
}

// IP based access limitation
do_checkIP('opac');
do_checkIP('opac-member');

// Required flie
require SIMBIO . 'simbio_DB/simbio_dbop.inc.php';
require LIB . 'member_logon.inc.php';

// check if member already logged in
$is_member_login = utility::isMemberLogin();

$info = __('Welcome to Member\'s Area where you can view your current loan information and view your membership status.');
if(isset($_SESSION['info'])){
    $info .= PHP_EOL.'<div class="alert alert-'.$_SESSION['info']['status'].'">'.$_SESSION['info']['data'].'</div>';
    unset($_SESSION['info']);
    $_SESSION['m_mark_biblio'] = array();
}

// member's password changing flags
define('CURR_PASSWD_WRONG', -1);
define('PASSWD_NOT_MATCH', -2);
define('CANT_UPDATE_PASSWD', -3);

// if member is logged out
if (isset($_GET['logout']) && $_GET['logout'] == '1') {
    // write log
    utility::writeLogs($dbs, 'member', $_SESSION['email']??'', 'Login', $_SESSION['member_name']??'' . ' Log Out from address ' . ip());
    // completely destroy session cookie
    simbio_security::destroySessionCookie(null, MEMBER_COOKIES_NAME, SWB, false);
    header('Location: index.php?p=member');
    header('Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0');
    header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
    header('Pragma: no-cache');
    exit();
}

// if there is member login action
if (isset($_POST['logMeIn']) && !$is_member_login) {
    if (!\Volnix\CSRF\CSRF::validate($_POST)) {
        session_unset();
        echo '<script type="text/javascript">';
        echo 'alert("Invalid login form!");';
        echo 'location.href = \'index.php?p=member\';';
        echo '</script>';
        exit();
    }
    $username = trim(strip_tags($_POST['memberID']));
    $password = trim(strip_tags($_POST['memberPassWord']));
    
    // check if username or password is empty
    if (!$username OR !$password) {
        echo '<div class="errorBox">' . __('Please fill your Username and Password to Login!') . '</div>';
    } else {
        # <!-- Captcha form processing - start -->
        if ($sysconf['captcha']['member']['enable']) {
            if ($sysconf['captcha']['member']['type'] == 'recaptcha') {
                require_once LIB . $sysconf['captcha']['member']['folder'] . '/' . $sysconf['captcha']['member']['incfile'];
                $privatekey = $sysconf['captcha']['member']['privatekey'];
                $resp = recaptcha_check_answer($privatekey, ip(), $_POST["g-recaptcha-response"]);
                if (!$resp->is_valid) {
                    session_unset();
                    header("location:index.php?p=member&captchaInvalid=true");
                    die();
                }
            }
        }
        # <!-- Captcha form processing - end -->
        session_regenerate_id(true);
        $logon = new member_logon($username, $password, $sysconf['auth']['member']['method']);
        if ($sysconf['auth']['member']['method'] === 'LDAP') {
            $ldap_configs = $sysconf['auth']['member'];
        }
        if ($logon->valid($dbs)) {
            utility::writeLogs($dbs, 'member', $username, 'Login', sprintf(__('Login success for member %s from address %s'),$username,ip()));
            // Never redirect a successful login to a user-supplied external URL.
            header('Location: index.php?p=member');
            exit();
        } else {
            utility::writeLogs($dbs, 'member', $username, 'Login', sprintf(__('Login FAILED for member %s from address %s'),$username,ip()));
            $msg = '<div class="errorBox">' . __('Login FAILED! Wrong username or password!') . '</div>';
            simbio_security::destroySessionCookie($msg, MEMBER_COOKIES_NAME, SWB, false);
        }
    }
}

// biblio basket add process
if ($is_member_login) {
    if (isset($_POST['biblio'])) {
        if (!is_array($_POST['biblio']) && is_scalar($_POST['biblio'])) {
            $_tmp_biblio = $_POST['biblio'];
            unset($_POST['biblio']);
            $_POST['biblio'][] = $_tmp_biblio;
        }
        // check reserve limit
        if ((count($_SESSION['m_mark_biblio']) + count($_POST['biblio'])) > $sysconf['max_biblio_mark']) {
            $status = false;
            $message = 'Maximum ' . $sysconf['max_biblio_mark'] . ' titles can be added to basket!';
            $info = '<span style="font-size: 120%; font-weight: bold; color: red;">' . $message . '</span>';
        } else {
            foreach ($_POST['biblio'] as $biblio) {
                $biblio = (integer)$biblio;
                $_SESSION['m_mark_biblio'][$biblio] = $biblio;
            }
            $status = true;
            $message = __('Title has been added in the basket.');
        }

        if (isset($_POST['callback']) && $_POST['callback'] === 'json') {
            $res = [
                'status' => $status,
                'message' => $message,
                'count' => count($_SESSION['m_mark_biblio'])
            ];
            header('Content-type: application/json');
            echo json_encode($res);
            exit();
        }
    }
} else {
    if (isset($_POST['callback']) && $_POST['callback'] === 'json') {
        $res = [
            'status' => false,
            'message' => 'Please, login first!',
            'count' => 0
        ];
        http_response_code(401);
        header('Content-type: application/json');
        echo json_encode($res);
        exit();
    }
}

// biblio basket remove process
if (isset($_GET['rm_biblio'])) {
    if (!is_array($_GET['rm_biblio']) && is_scalar($_GET['rm_biblio'])) {
        $_tmp_biblio = $_GET['rm_biblio'];
        unset($_GET['rm_biblio']);
        $_GET['rm_biblio'][] = $_tmp_biblio;
    }
    foreach ($_GET['rm_biblio'] as $biblio) {
        $biblio = (integer)$biblio;
        unset($_SESSION['m_mark_biblio'][$biblio]);
    }
}

// biblio basket item removal process
if (isset($_POST['basketRemove']) && isset($_POST['basket']) && count($_POST['basket']) > 0) {
    foreach ($_POST['basket'] as $basket_item) {
        unset($_SESSION['m_mark_biblio'][$basket_item]);
    }
}

// biblio basket clear process
if (isset($_POST['clear_biblio'])) {
    $_SESSION['m_mark_biblio'] = array();
}

if ($is_member_login) :

    // Refresh the photo from the database because the login session can contain
    // an old image value when librarians update a member photo from admin.
    $member_image_value = $_SESSION['m_image'] ?? '';
    $member_image_q = $dbs->query(
        "SELECT member_image FROM member WHERE member_id = '" .
        $dbs->escape_string($_SESSION['mid']) . "' LIMIT 1"
    );
    if ($member_image_q && ($member_image_data = $member_image_q->fetch_assoc())) {
        $member_image_value = trim((string) ($member_image_data['member_image'] ?? ''));
        $_SESSION['m_image'] = $member_image_value;
    }

    if (filter_var($member_image_value, FILTER_VALIDATE_URL)) {
        $member_image_url = $member_image_value;
    } else {
        $member_image = $member_image_value !== '' && file_exists(IMGBS . 'persons/' . basename($member_image_value))
            ? basename($member_image_value)
            : 'person.png';
        $member_image_url = SWB . 'images/persons/' . rawurlencode($member_image);
    }

    // require file
    require SIMBIO . 'simbio_GUI/table/simbio_table.inc.php';
    require SIMBIO . 'simbio_DB/datagrid/simbio_dbgrid.inc.php';
    require SIMBIO . 'simbio_GUI/paging/simbio_paging.inc.php';
    require SIMBIO . 'simbio_UTILS/simbio_date.inc.php';

    /*
       * Function to show membership detail of logged in member
       *
       * @return      string
       */
    function showMemberDetail()
    {
        // show the member information
        $_detail = '<table class="memberDetail table table-striped" cellpadding="5" cellspacing="0">' . "\n";
        // member notes and pending information
        if ($_SESSION['m_membership_pending'] || $_SESSION['m_is_expired']) {
            $_detail .= '<tr>' . "\n";
            $_detail .= '<td class="key alterCell" width="15%"><strong>Notes</strong></td><td class="value alterCell2" colspan="3">';
            if ($_SESSION['m_is_expired']) {
                $_detail .= '<div style="color: #f00;">' . __('Your Membership Already EXPIRED! Please extend your membership.') . '</div>';
            }
            if ($_SESSION['m_membership_pending']) {
                $_detail .= '<div style="color: #f00;">' . __('Membership currently in pending state, no loan transaction can be made yet.') . '</div>';
            }
            $_detail .= '</td>';
            $_detail .= '</tr>' . "\n";
        }
        $_detail .= '<tr>' . "\n";
        $_detail .= '<td class="key alterCell" width="15%"><strong>' . __('Member Name') . '</strong></td><td class="value alterCell2" width="30%">' . $_SESSION['m_name'] . '</td>';
        $_detail .= '<td class="key alterCell" width="15%"><strong>' . __('Member ID') . '</strong></td><td class="value alterCell2" width="30%">' . $_SESSION['mid'] . '</td>';
        $_detail .= '</tr>' . "\n";
        $_detail .= '<tr>' . "\n";
        $_detail .= '<td class="key alterCell" width="15%"><strong>' . __('Member Email') . '</strong></td><td class="value alterCell2" width="30%">' . $_SESSION['m_email'] . '</td>';
        $_detail .= '<td class="key alterCell" width="15%"><strong>' . __('Member Type') . '</strong></td><td class="value alterCell2" width="30%">' . $_SESSION['m_member_type'] . '</td>';
        $_detail .= '</tr>' . "\n";
        $_detail .= '<tr>' . "\n";
        $_detail .= '<td class="key alterCell" width="15%"><strong>' . __('Register Date') . '</strong></td><td class="value alterCell2" width="30%">' . $_SESSION['m_register_date'] . '</td>';
        $_detail .= '<td class="key alterCell" width="15%"><strong>' . __('Expiry Date') . '</strong></td><td class="value alterCell2" width="30%">' . $_SESSION['m_expire_date'] . '</td>';
        $_detail .= '</tr>' . "\n";
        $_detail .= '<tr>' . "\n";
        $_detail .= '<td class="key alterCell" width="15%"><strong>' . __('Institution') . '</strong></td>'
            . '<td class="value alterCell2" colspan="3">' . $_SESSION['m_institution'] . '</td>';
        $_detail .= '</tr>' . "\n";
        $_detail .= '</table>' . "\n";


        return $_detail;
    }

    /*
       * Function to show member change password form
       *
       * @return      string
       */
    function changePassword()
    {
        // show the member information
        $_form = '<form id="memberChangePassword" method="post" action="index.php?p=member&sec=my_account">' . "\n";
        $_form .= '<table class="memberDetail table table-striped" cellpadding="5" cellspacing="0">' . "\n";
        $_form .= '<tr>' . "\n";
        $_form .= '<td class="key alterCell" width="20%"><strong>' . __('Current Password') . '</strong></td>';
        $_form .= '<td class="value alterCell2"><input type="password" name="currPass" class="form-control" placeholder="Enter current password" /></td>';
        $_form .= '</tr>' . "\n";
        $_form .= '<tr>' . "\n";
        $_form .= '<td class="key alterCell" width="20%"><strong>' . __('New Password') . '</strong></td>';
        $_form .= '<td class="value alterCell2"><input type="password" name="newPass" class="form-control" placeholder="Enter new password" /></td>';
        $_form .= '</tr>' . "\n";
        $_form .= '<tr>' . "\n";
        $_form .= '<td class="key alterCell" width="20%"><strong>' . __('Confirm Password') . '</strong></td>';
        $_form .= '<td class="value alterCell2"><input type="password" name="newPass2" class="form-control" placeholder="Confirm new password" /></td>';
        $_form .= '</tr>' . "\n";
        $_form .= '<tr>' . "\n";
        $_form .= '<td class="alterCell2" colspan="2"><input class="btn btn-primary" type="submit" id="loginButton" name="changePass" value="' . __('Change Password') . '" /></td>';
        $_form .= '</tr>' . "\n";
        $_form .= '</table>' . "\n";
        $_form .= '</form>' . "\n";

        return $_form;
    }

    /*
       * Function to process member's password changes
       *
       * @param       string      $str_curr_pass = member's current password
       * @param       string      $str_new_pass = member's new password request
       * @param       string      $str_conf_new_pass = member's new password request confirmation
       * @return      boolean     true on success, false on failed
       */
    function procChangePassword($str_curr_pass, $str_new_pass, $str_conf_new_pass)
    {
        global $dbs;
        // get hash from db
        $_str_pass_sql = sprintf('SELECT mpasswd FROM member
            WHERE member_id=\'%s\'', $dbs->escape_string(trim($_SESSION['mid'])));
        $_str_pass_q = $dbs->query($_str_pass_sql);
        $_str_pass_d = $_str_pass_q->fetch_row();
        $verified = password_verify($str_curr_pass, $_str_pass_d[0]);
        // current password checking
        // $_sql_pass_check = sprintf('SELECT member_id FROM member
        //     WHERE mpasswd=MD5(\'%s\') AND member_id=\'%s\'',
        //     $dbs->escape_string(trim($str_curr_pass)), $dbs->escape_string(trim($_SESSION['mid'])));
        // $_pass_check = $dbs->query($_sql_pass_check);
        if ($verified) {
            $str_new_pass = trim($str_new_pass);
            $str_conf_new_pass = trim($str_conf_new_pass);
            // password confirmation check
            if ($str_new_pass && $str_conf_new_pass && ($str_new_pass === $str_conf_new_pass)) {
                $_new_password = password_hash($str_conf_new_pass, PASSWORD_BCRYPT);
                $_sql_update_mpasswd = sprintf('UPDATE member SET mpasswd=\'%s\'
                    WHERE member_id=\'%s\'', $dbs->escape_string($_new_password), $dbs->escape_string(trim($_SESSION['mid'])));
                @$dbs->query($_sql_update_mpasswd);
                if (!$dbs->error) {
                    return true;
                } else {
                    return CANT_UPDATE_PASSWD;
                }
            } else {
                return PASSWD_NOT_MATCH;
            }
        } else {
            return CURR_PASSWD_WRONG;
        }
    }

    /*
       * Function to show list of logged in member loan
       *
       * @param       int         number of loan records to show
       * @return      string
       */
    function showLoanList($num_recs_show = 20)
    {
        global $dbs;

        // table spec
        $_table_spec = 'loan AS l
            LEFT JOIN member AS m ON l.member_id=m.member_id
            LEFT JOIN item AS i ON l.item_code=i.item_code
            LEFT JOIN biblio AS b ON i.biblio_id=b.biblio_id';

        // create datagrid
        $_loan_list = new simbio_datagrid();
        $_loan_list->disable_paging = true;
        $_loan_list->table_ID = 'loanlist';
        $_loan_list->setSQLColumn('l.item_code AS \'' . __('Item Code') . '\'',
            'b.title AS \'' . __('Title') . '\'',
            'l.loan_date AS \'' . __('Loan Date') . '\'',
            'l.due_date AS \'' . __('Due Date') . '\'');
        $_loan_list->setSQLorder('l.loan_date DESC');
        $_criteria = sprintf('m.member_id=\'%s\' AND l.is_lent=1 AND is_return=0 ', $_SESSION['mid']);
        $_loan_list->setSQLCriteria($_criteria);

        // modify column value
        $_loan_list->modifyColumnContent(3, 'callback{showOverdue}');
        // set table and table header attributes
        $_loan_list->table_attr = 'align="center" class="memberLoanList table table-striped" cellpadding="5" cellspacing="0"';
        $_loan_list->table_header_attr = 'class="dataListHeader" style="font-weight: bold;"';
        $_loan_list->using_AJAX = false;
        // return the result
        $_result = $_loan_list->createDataGrid($dbs, $_table_spec, $num_recs_show);
        $_result = '<div class="memberLoanListInfo my-3">' . $_loan_list->num_rows . ' ' . __('item(s) currently on loan') . ' | <a href="?p=download_current_loan" class="btn btn-sm btn-outline-primary"><i class="fa fa-download"></i>&nbsp;&nbsp;' . __('Download All Current Loan') . '</a></div>' . "\n" . $_result;
        return $_result;
    }

    /* callback function to show overdue */
    function showOverdue($obj_db, $array_data)
    {
        $_curr_date = date('Y-m-d');
        if (simbio_date::compareDates($array_data[3], $_curr_date) == $_curr_date) {
            return '<strong style="color: #f00;">' . $array_data[3] . ' ' . __('OVERDUED') . '</strong>';
        } else {
            return $array_data[3];
        }
    }

    /* Experimental Loan History - start */
    function showLoanHist($num_recs_show = 20)
    {
        global $dbs;

        // table spec
        $_table_spec = 'loan AS l
            LEFT JOIN member AS m ON l.member_id=m.member_id
            LEFT JOIN item AS i ON l.item_code=i.item_code
            LEFT JOIN biblio AS b ON i.biblio_id=b.biblio_id';

        // create datagrid
        $_loan_hist = new simbio_datagrid();
        $_loan_hist->disable_paging = true;
        $_loan_hist->table_ID = 'loanhist';
        $_loan_hist->setSQLColumn('l.item_code AS \'' . __('Item Code') . '\'',
            'b.title AS \'' . __('Title') . '\'',
            'l.loan_date AS \'' . __('Loan Date') . '\'',
            'l.return_date AS \'' . __('Return Date') . '\'');
        $_loan_hist->setSQLorder('l.loan_date DESC');
        $_criteria = sprintf('m.member_id=\'%s\' AND l.is_lent=1 AND is_return=1 ', $_SESSION['mid']);
        $_loan_hist->setSQLCriteria($_criteria);

        // modify column value
        #$_loan_hist->modifyColumnContent(3, 'callback{showOverdue}');
        // set table and table header attributes
        $_loan_hist->table_attr = 'align="center" class="memberLoanList table table-striped" cellpadding="5" cellspacing="0"';
        $_loan_hist->table_header_attr = 'class="dataListHeader" style="font-weight: bold;"';
        $_loan_hist->using_AJAX = false;
        // return the result
        $_result = $_loan_hist->createDataGrid($dbs, $_table_spec, $num_recs_show);
        $_result = '<div class="memberLoanHistInfo my-3"> &nbsp;' . $_loan_hist->num_rows . ' ' . __('item(s) loan history') . ' | <a href="?p=download_loan_history" class="btn btn-sm btn-outline-primary"><i class="fa fa-download"></i>&nbsp;&nbsp;' . __('Download All Loan History') . '</a></div>' . "\n" . $_result;
        return $_result;
    }

    /*
       * Function to show member collection basket
       *
       * @param       int         number of loan records to show
       * @return      string
       */
    function showBasket($num_recs_show = 20)
    {
        global $dbs;

        // table spec
        $_table_spec = 'biblio AS b';

        // create datagrid
        $_loan_list = new simbio_datagrid();
        $_loan_list->table_ID = 'basket';
        $_loan_list->setSQLColumn('b.biblio_id AS \'' . __('Remove') . '\'', 'b.title AS \'' . __('Title') . '\'');
        $_loan_list->setSQLorder('b.last_update DESC');
        $_criteria = 'biblio_id = 0';
        if (count($_SESSION['m_mark_biblio']) > 0) {
            $_ids = '';
            foreach ($_SESSION['m_mark_biblio'] as $_biblio) {
                $_ids .= (integer)$_biblio . ',';
            }
            $_ids = substr_replace($_ids, '', -1);
            $_criteria = "b.biblio_id IN ($_ids)";
        }
        $_loan_list->setSQLCriteria($_criteria);
        $_loan_list->column_width[0] = '5%';
        $_loan_list->modifyColumnContent(1, 'callback{titleLink}');
        function titleLink($db, $data)
        {
            return '<a target="_blank" href="index.php?p=show_detail&id=' . $data[0] . '">' . $data[1] . '</a>';
        }
        $_loan_list->modifyColumnContent(0, '<input type="checkbox" name="basket[]" class="basketItem" value="{column_value}" />');

        // set table and table header attributes
        $_loan_list->table_attr = 'align="center" class="memberBasketList table table-striped" cellpadding="5" cellspacing="0"';
        $_loan_list->table_header_attr = 'class="dataListHeader" style="font-weight: bold;"';
        $_loan_list->using_AJAX = false;
        // return the result
        $_result = '<form name="memberBasketListForm" id="memberBasketListForm" action="index.php?p=member" method="post">' . "\n";
        $_datagrid = $_loan_list->createDataGrid($dbs, $_table_spec, $num_recs_show);
        $_actions = '<div class="memberBasketAction my-3">';
        $_actions .= '<a href="index.php?p=member&sec=title_basket" class="btn btn-sm btn-primary basket reserve"><i class="fa fa-save"></i>&nbsp;&nbsp;' . __('Reserve title(s) on Basket') . '</a> ';
        $_actions .= '<a href="index.php?p=member&sec=title_basket" class="btn btn-sm btn-secondary basket clearAll" postdata="clear_biblio=1"><i class="fa fa-eraser"></i>&nbsp;&nbsp;' . __('Clear Basket') . '</a> ';
        $_actions .= '<a href="index.php?p=member&sec=title_basket" class="btn btn-sm btn-secondary basket clearOne"><i class="fa fa-trash"></i>&nbsp;&nbsp;' . __('Remove selected title(s) from Basket') . '</a> ';
        $_actions .= '</div>';
        $_result .= '<div class="memberBasketInfo">' . $_loan_list->num_rows . ' ' . __('title(s) on basket') . $_actions . '</div>' . "\n" . $_datagrid;
        $_result .= "\n</form>";

        return $_result;
    }

    /*
       * Function to send reservation e-mail for titles in basket
       *
       * @return      array
       */
    function sendReserveMail()
    {
        global $dbs;

        if (count($_SESSION['m_mark_biblio']) === 0) return ['status' => 'ERROR', 'message' => 'No Titles to reserve'];
        
        $mail = \SLiMS\Mail::to(config('mail.from'), config('mail.from_name'));

        try {
            // additional recipient
            if (is_array(config('mail.add_recipients'))) {
                foreach (config('mail.add_recipients') as $recipients) {
                    \SLiMS\Mail::to($recipients['from'], $recipients['from_name']);
                }
            }

            // Template
            include SB . 'template/reserveMail.php';
            $reserveTemplate = new reserveMail;
            $reserveTemplate->setMinify(true);

            // CC
            $mail->addCC($_SESSION['m_email'], $_SESSION['m_name']);
            $mail->subject('Reservation request from Member ' . $_SESSION['m_name'] . ' (' . $_SESSION['m_email'] . ')')
                 ->loadTemplate($reserveTemplate)
                 ->send();

            // write to system log
            utility::writeLogs($dbs, 'member', isset($_SESSION['mid']) ? $_SESSION['mid'] : '0', 'membership', 'Reservation notification e-mail sent to ' . $_SESSION['m_email'], 'Reservation', 'Add');

            // sent response
            return ['status' => 'SENT', 'message' => 'Reservation notification e-mail sent to ' . $_SESSION['m_email']];
        } catch (Exception $exception) {
            // write to system log
            utility::writeLogs($dbs, 'member', isset($_SESSION['mid']) ? $_SESSION['mid'] : '0', 'membership', 'FAILED to send reservation e-mail to ' . $_SESSION['m_email'] . ' (' . $mail->ErrorInfo . ')');

            return ['status' => 'ERROR', 'message' => "Message could not be sent. Mailer Error: {$mail->ErrorInfo}"];
        }
    }

    function saveReserve($dbs, $sysconf)
    {

        if (count($_SESSION['m_mark_biblio']) > 0) {
            
            // cek dahulu, batas reservasi apakah sudah tercapai?
            if (($check = _isReserveAlowed($dbs)) !== true) return $check;

            $result = [];
            $sql_op = new simbio_dbop($dbs);
            $reserve['member_id'] = $_SESSION['mid'];

            foreach ($_SESSION['m_mark_biblio'] as $_index => $_biblio) {
                $id = (integer)$_biblio;
                $biblio = api::biblio_load($dbs, $id);

                // skip if already reseve this collection
                if(_isAlreadyReserved($dbs, $id)) {
                    $result[] = ['status' => 'SUCCESS', 'message' => sprintf(__('%s already reseved'), $biblio['title'])];
                    unset($_SESSION['m_mark_biblio'][$_index]);
                    continue;
                }

                // cek ketersediaan item,
                if(count($biblio['items'] ?? []) > 0) {
                    
                    if($sysconf['reserve_on_loan_only']) {
                        // ambil secara random dari koleksi yang dipinjam
                        $item_code = _getItemReserveFromLoan($dbs);
                    } else {
                        // Semua item bisa direservasi
                        $item_code = _getItemReserve($dbs, $id);
                    }

                    if(is_null($item_code)) {
                        $result[] = ['status' => 'ERROR', 'message' => sprintf(__('Item for %s is available for loan'), $biblio['title'])];
                    } else {
                        $reserve['biblio_id'] = $id;
                        $reserve['item_code'] = $item_code;
                        $reserve['reserve_date'] = date('Y-m-d H:i:s');
                        if($sql_op->insert('reserve', $reserve)) {
                            $result[] = ['status' => 'SUCCESS', 'message' => sprintf(__('%s reserved successfully'), $biblio['title'])];
                            unset($_SESSION['m_mark_biblio'][$_index]);
                        } else {
                            $debug_message = ENVIRONMENT == 'development' ? $sql_op->error : '';
                            $result[] = ['status' => 'ERROR', 'message' => sprintf(__('Reserve %s failed. '), $biblio['title']) . $debug_message ];
                        }
                    }

                } else {
                    // jika tidak memiliki item, maka tidak dapat direservasi.
                    $result[] = ['status' => 'ERROR', 'message' => sprintf(__('No item available to be reserved for %s'), $biblio['title'])];
                }
                
            }

            return $result;
        } else {
            return array('status' => 'ERROR', 'message' => __('No Titles to reserve'));
        }
    }

    function _isReserveAlowed($dbs) {

        // cek apakah di keanggotaan diijikan untuk reservasi
        if ($_SESSION['m_can_reserve'] == '0') return ['status' => 'ERROR', 'message' => __('Reservation not allowed')];;

        // hitung yang sedang direservasi
        $sql = "SELECT COUNT(reserve_id) FROM reserve WHERE member_id='%s'";
        $query = $dbs->query(sprintf($sql, $_SESSION['mid']));
        $data = $query->fetch_row();
        
        // hitung tinggal berapa kesempatan untuk reservasinya
        return ($data[0]+count($_SESSION['m_mark_biblio'])) > (int)$_SESSION['m_reserve_limit'] ? ['status' => 'ERROR', 'message' => __('Reserve limit reached')] : 
            (count($_SESSION['m_mark_biblio']) > (int)$_SESSION['m_reserve_limit'] ? ['status' => 'ERROR', 'message' => sprintf(__('Maximum reserve limit is %d collection'), (int)$_SESSION['m_reserve_limit'])] : true);
    }

    function _getItemReserve($dbs, $biblio_id)
    {
        $sql = "SELECT item_code FROM item WHERE biblio_id='%s' ORDER BY RAND() ASC LIMIT 1";
        $query = $dbs->query(sprintf($sql, $biblio_id));
        $data = $query->fetch_row();
        return $data[0] ?? null;
    }

    function _getItemReserveFromLoan($dbs)
    {
        $sql = "SELECT item_code, due_date FROM loan WHERE is_lent=1 AND is_return=0 ORDER BY RAND() ASC LIMIT 1";
        $query = $dbs->query($sql);
        $data = $query->fetch_row();
        return $data[0] ?? null;
    }

    function _isAlreadyReserved($dbs, $biblio_id)
    {
        $sql = "SELECT member_id FROM reserve WHERE biblio_id='%s' AND member_id='%s'";
        $query = $dbs->query(sprintf($sql, $biblio_id, $_SESSION['mid']));
        return $query->num_rows > 0;
    }

    // if there is change password request
    if (isset($_POST['changePass']) && $sysconf['auth']['member']['method'] == 'native') {
        $change_pass = procChangePassword($_POST['currPass'], $_POST['newPass'], $_POST['newPass2']);
        if ($change_pass === true) {
            $info = '<span style="font-size: 120%; font-weight: bold; color: #28a745;">' . __('Your password have been changed successfully.') . '</span>';
        } else {
            if ($change_pass === CURR_PASSWD_WRONG) {
                $info = __('Current password entered WRONG! Please insert the right password!');
            } else if ($change_pass === PASSWD_NOT_MATCH) {
                $info = __('Password confirmation FAILED! Make sure to check undercase or uppercase letters!');
            } else {
                $info = __('Password update FAILED! ERROR ON DATABASE!');
            }
            $info = '<span style="font-size: 120%; font-weight: bold; color: red;">' . $info . '</span>';
        }
    }

    // send reserve e-mail
    if (isset($_POST['sendReserve']) && $_POST['sendReserve'] == 1) {
        // Make a notification for librarian or member
        \SLiMS\Plugins::getInstance()->execute('custom_reserve_notification');
        // save reservation to database
        if ($sysconf['reserve_direct_database'] ?? false) {
            header('content-type: application/json');
            echo json_encode(saveReserve($dbs, $sysconf));
            exit;
        } else {
            // by email
            $mail = sendReserveMail();
            if ($mail['status'] != 'ERROR') {
                $_SESSION['info']['data'] = __('Reservation e-mail sent successfully!. please contact librarians for further info.');
                $_SESSION['info']['status'] = 'success';
            } else {
                $_SESSION['info']['data'] = '<span style="font-size: 120%; font-weight: bold; color: red;">'.__(sprintf('Reservation e-mail FAILED to sent with error: %s Please contact administrator!', $mail['message'])).'</span>';
                $_SESSION['info']['status'] = 'danger';
            }
            exit;
        }

    }

    ?>

    <script>document.documentElement.classList.add('member-plugin-fullwidth');</script>
    <style>
        html.member-plugin-fullwidth .s-main-page .s-main-content.container { width:100% !important; max-width:none !important; padding-left:32px !important; padding-right:32px !important; }
        html.member-plugin-fullwidth .s-main-page .s-main-content > .row { width:100% !important; max-width:none !important; margin-left:0 !important; margin-right:0 !important; }
        html.member-plugin-fullwidth .s-main-page .s-main-content > .row > .col-lg-8,
        html.member-plugin-fullwidth .s-main-page .s-main-content > .row > .col-sm-9,
        html.member-plugin-fullwidth .s-main-page .s-main-content > .row > .col-xs-12 { flex:0 0 100% !important; width:100% !important; max-width:100% !important; padding-left:0 !important; padding-right:0 !important; }
        #member-area-plugin { display:flex; width:100%; max-width:none; margin:24px 0; color:#273444; font-family:Arial,sans-serif; line-height:1.5; }
        #member-area-plugin * { box-sizing:border-box; }
        #member-area-plugin #member_sidebar { flex:0 0 260px; width:260px; padding:24px; background:#f3f5f7; border-radius:12px 0 0 12px; }
        #member-area-plugin #member_sidebar img { display:block; width:100%; max-width:180px; height:auto; margin:0 auto 18px; border-radius:10px; box-shadow:0 3px 12px rgba(0,0,0,.15); }
        #member-area-plugin #member_content { flex:1 1 auto; min-width:0; padding:28px; background:#fff; border:1px solid #e1e6eb; border-radius:0 12px 12px 0; }
        #member-area-plugin h1 { margin:8px 0; font-size:28px; }
        #member-area-plugin h2 { margin:0 0 22px; font-size:24px; }
        #member-area-plugin h3 { margin:20px 0 12px; }
        #member-area-plugin .btn { display:inline-block; padding:9px 14px; border:0; border-radius:6px; color:#fff; text-decoration:none; cursor:pointer; font-size:14px; text-align:center; }
        #member-area-plugin .btn-block { display:block; width:100%; margin:8px 0; }
        #member-area-plugin .btn-primary { background:#1261a0; }
        #member-area-plugin .btn-secondary { background:#5d6d7e; }
        #member-area-plugin .member-card-print { display:flex; align-items:center; justify-content:center; gap:8px; margin:12px 0 10px; padding:11px 14px; color:#fff; background:linear-gradient(135deg,#1261a0,#0b7fab); border-radius:8px; box-shadow:0 3px 8px rgba(18,97,160,.25); font-weight:600; transition:transform .15s ease,box-shadow .15s ease; }
        #member-area-plugin .member-card-print:hover { color:#fff; transform:translateY(-1px); box-shadow:0 5px 12px rgba(18,97,160,.32); }
        #member-area-plugin .member-card-print svg { width:18px; height:18px; fill:currentColor; }
        #member-area-plugin .btn-danger { background:#c0392b; }
        #member-area-plugin .btn-warning { background:#d68910; }
        #member-area-plugin .btn-sm { padding:5px 9px; font-size:12px; }
        #member-area-plugin .nav { display:flex; flex-wrap:wrap; gap:5px; margin:24px 0 0; padding:0; list-style:none; border-bottom:1px solid #d9e0e6; }
        #member-area-plugin .nav-item { margin:0; list-style:none; }
        #member-area-plugin .nav-link { display:block; padding:10px 14px; color:#1261a0; text-decoration:none; border-radius:7px 7px 0 0; }
        #member-area-plugin .nav-link:hover, #member-area-plugin .nav-link.active { color:#fff; background:#1261a0; }
        #member-area-plugin .form-container { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px 24px; }
        #member-area-plugin .form-group, #member-area-plugin .form-group-full { min-width:0; }
        #member-area-plugin .form-group-full { grid-column:1 / -1; }
        #member-area-plugin label { display:block; margin-bottom:6px; font-weight:600; }
        #member-area-plugin label span[aria-hidden="true"] { color:#c0392b; }
        #member-area-plugin label input[type="checkbox"] { margin-right:6px; }
        #member-area-plugin .form-control { display:block; width:100%; min-height:40px; padding:8px 11px; border:1px solid #b9c3cc; border-radius:6px; background:#fff; color:#273444; font:inherit; }
        #member-area-plugin textarea.form-control { min-height:100px; resize:vertical; }
        #member-area-plugin .table { width:100%; border-collapse:collapse; margin-top:14px; }
        #member-area-plugin .table th, #member-area-plugin .table td { padding:10px; border:1px solid #d9e0e6; text-align:left; vertical-align:top; }
        #member-area-plugin .table th { background:#f3f5f7; }
        #member-area-plugin .alert { margin:12px 0; padding:12px 15px; border-radius:6px; }
        #member-area-plugin .alert-success { color:#155724; background:#d4edda; }
        #member-area-plugin .alert-danger { color:#721c24; background:#f8d7da; }
        #member-area-plugin .d-none { display:none; }
        @media (max-width:768px) {
            html.member-plugin-fullwidth .s-main-page .s-main-content.container { padding-left:12px !important; padding-right:12px !important; }
            #member-area-plugin { display:block; margin:10px auto; }
            #member-area-plugin #member_sidebar { width:100%; border-radius:10px 10px 0 0; }
            #member-area-plugin #member_content { padding:18px; border-radius:0 0 10px 10px; }
            #member-area-plugin .form-container { grid-template-columns:1fr; }
            #member-area-plugin .form-group-full { grid-column:auto; }
            #member-area-plugin .table { display:block; overflow-x:auto; }
        }
    </style>
    <div class="d-flex" id="member-area-plugin">
        <div style="width: 16rem;" class="bg-grey-light p-4" id="member_sidebar">
            <div class="p-4">
                <img src="<?= $member_image_url ?>" alt="member photo" class="rounded shadow">
            </div>
            <a href="index.php?p=member_card" target="print_member_card" class="btn btn-block member-card-print">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V2h12v7h1a3 3 0 0 1 3 3v6h-4v4H6v-4H2v-6a3 3 0 0 1 3-3h1zm2-5v5h8V4H8zm8 16v-5H8v5h8zm3-6a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/></svg>
                <span>Cetak Kartu Anggota</span>
            </a>
            <a href="index.php?p=member&logout=1" class="btn btn-danger btn-block"><i
                        class="fas fa-sign-out-alt mr-2"></i><?php echo __('LOGOUT'); ?></a>
        </div>
        <iframe name="print_member_card" title="Cetak Kartu Anggota" hidden style="display:none !important;width:0;height:0;border:0;"></iframe>
        <div class="flex-grow-1 p-4" id="member_content">
            <div class="text-sm text-grey-dark">
                <?php
                if ($_SESSION['m_membership_pending']) :
                    $info = 'Your member status is pending state! Please contact system administrator for more detail.';
                    ?>
                    <i class="fas fa-lock mr-2 text-red"></i>Member status pending
                <?php
                elseif ($_SESSION['m_is_expired']) :
                    $info = 'Your member status is expired state! Please contact system administrator for more detail.';
                    ?>
                    <i class="far fa-calendar-times mr-2 text-red"></i>Member expired
                <?php else: ?>
                    <i class="far fa-user mr-2 text-green"></i><?php echo $_SESSION['m_member_type']; ?>
                <?php endif; ?>
            </div>
            <h1 class="mb-2">Hi, <?php echo $_SESSION['m_name']; ?></h1>
            <p id="info" class="w-75 mb-4">
                <?php echo $info; ?>
            </p>
            <div class="row"></div>
            <div class="my-4">
                <ul class="nav nav-tabs nav-fill">
                    <?php
                    $name_parts = explode(' ', $_SESSION['m_name']);
                    $short_name = implode(' ', array_slice($name_parts, 0, 2));
                    $tabs_menus = [
                        'current_loan' => [
                            'text' => __('Loan'),
                            'link' => 'index.php?p=member'
                        ],
                        'title_basket' => [
                            'text' => __('Title Basket'),
                            'link' => 'index.php?p=member&sec=title_basket'
                        ],
                        'my_account' => [
                            'text' => __('My Account'),
                            'link' => 'index.php?p=member&sec=my_account'
                        ],
                         'database_cards' => [
                            'text' => __('My Resources'),
                            'link' => 'index.php?p=member&sec=database_cards'
                        ],
                         'my_card' => [
                            'text' => __('My Card'),
                            'link' => 'index.php?p=member&sec=my_card'
                        ],
                         'usul_buku' => [
                            'text' => __('Usul Buku'),
                            'link' => 'index.php?p=member&sec=usul_buku'
                        ]
                    ];
                    $section = isset($_GET['sec']) ? trim($_GET['sec']) : 'current_loan';
                    foreach ($tabs_menus as $km => $kv) {
                        $active = $section === $km ? 'active' : '';
                        $m = '<li class="nav-item">';
                        $m .= '<a class="nav-link ' . $active . '" href="' . $kv['link'] . '">' . $kv['text'] . '</a>';
                        $m .= '</li>';
                        echo $m;
                    }
                    ?>
                </ul>
                <div class="bg-white border-right border-bottom border-left p-4">
                    <?php
                    switch ($section) {
                        case 'current_loan':
                            echo '<div class="tagline">';
                            echo '<div class="memberInfoHead">' . __('My Current Loan') . '</div>' . "\n";
                            echo '</div>';
                            echo showLoanList();
                            echo '</br><hr></br>';

                            echo '<div class="tagline">';
                            echo '<div class="memberInfoHead">' . __('My Loan History') . '</div>' . "\n";
                            echo '</div>';
                            echo showLoanHist();
                            break;
                        case 'title_basket':
                            echo '<div class="tagline">';
                            echo '<div class="memberInfoHead">' . __('My Title Basket') . '</div>' . "\n";
                            echo '</div>';
                            echo showBasket();
                            break;
                        
                        case 'my_account':
                            echo '<div class="tagline">';
                            echo '<div class="memberInfoHead">' . __('Member Detail') . '</div>' . "\n";
                            echo '</div>';
                            echo showMemberDetail();
                            // change password only form NATIVE authentication, not for others such as LDAP
                            // if ($sysconf['auth']['member']['method'] == 'native') {
                                echo '<div class="tagline">';
                                echo '<div class="memberInfoHead mt-8">' . __('Change Password') . '</div>' . "\n";
                                echo '</div>';
                                echo changePassword();
                            // }
                            break;

                        // Add case by Agus Setyawan
                        case 'database_cards':
                        $pluginAssetBase = SWB . 'plugins/' . basename(dirname(__DIR__)) . '/pages/';
                        $databases = [
                            
                            [
                                'name' => 'PubMed',
                                'url' => 'https://pubmed.ncbi.nlm.nih.gov',
                                'background' => $pluginAssetBase . 'pubmed.png',
                                'description' => 'Database of biomedical literature from MEDLINE.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'DOAJ (Directory of Open Access Journals)',
                                'url' => 'https://doaj.org',
                                'background' => $pluginAssetBase . 'doaj.png',
                                'description' => 'A directory of high-quality, open access journals.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'PLOS ONE',
                                'url' => 'https://journals.plos.org/plosone/',
                                'background' => $pluginAssetBase . 'plosone.png',
                                'description' => 'An inclusive open-access journal for science.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'PubMed Central',
                                'url' => 'https://www.ncbi.nlm.nih.gov/pmc/',
                                'background' => $pluginAssetBase . 'pubmedcentral.png',
                                'description' => 'A free full-text archive of biomedical literature.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'Directory of Open Access Books',
                                'url' => 'https://www.doabooks.org',
                                'background' => $pluginAssetBase . 'doab.png',
                                'description' => 'Access a directory of open access books.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'ERIC (Education Resources Information Center)',
                                'url' => 'https://eric.ed.gov',
                                'background' => $pluginAssetBase . 'eric.png',
                                'description' => 'An open access database for educational literature.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'OAPEN',
                                'url' => 'https://www.oapen.org',
                                'background' => $pluginAssetBase . 'oapen.PNG',
                                'description' => 'Provides access to quality controlled open access books.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'BioMed Central',
                                'url' => 'https://www.biomedcentral.com',
                                'background' => $pluginAssetBase . 'biomedcentral.PNG',
                                'description' => 'Publishes open access journals in science, technology, and medicine.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'Open Library',
                                'url' => 'https://openlibrary.org',
                                'background' => $pluginAssetBase . 'openlibrary.PNG',
                                'description' => 'A digital library of free books accessible to all.',
                                'label' => 'Open Access'
                            ],
                            [
                                'name' => 'SpringerLink',
                                'url' => 'https://link.springer.com',
                                'background' => $pluginAssetBase . 'springerlink.PNG',
                                'description' => 'Access articles, books, and research from Springer.',
                                'label' => 'Hybrid'
                            ],
                            [
                                'name' => 'IEEE Xplore',
                                'url' => 'https://ieeexplore.ieee.org',
                                'background' => $pluginAssetBase . 'ieee.png',
                                'description' => 'A digital library for engineering and technology.',
                                'label' => 'Hybrid'
                            ],
                            [
                                'name' => 'ScienceDirect',
                                'url' => 'https://www.sciencedirect.com',
                                'background' => $pluginAssetBase . 'sciencedirect.png',
                                'description' => 'A leading full-text scientific database.',
                                'label' => 'Hybrid'
                            ],
                            [
                                'name' => 'EresourcesPnri',
                                'url' => 'https://e-resources.perpusnas.go.id/',
                                'background' => $pluginAssetBase . 'pnri.PNG',
                                'description' => 'Premium Resources from Indonesian Goverment.',
                                'label' => 'Hybrid'
                            ],
                            [
                                'name' => 'OneSearch',
                                'url' => 'https://onesearch.id/',
                                'background' => $pluginAssetBase . 'onesearch.PNG',
                                'description' => 'One-stop search for all public collections from libraries in Indonesia',
                                'label' => 'Indexer'
                            ],
                            [
                                'name' => 'Scopus',
                                'url' => 'https://www.scopus.com/',
                                'background' => $pluginAssetBase . 'scopus.png',
                                'description' => 'International Journal Indexer',
                                'label' => 'Indexer'
                            ],
                            [
                                'name' => 'Sinta',
                                'url' => 'https://sinta.kemdikbud.go.id/',
                                'background' => $pluginAssetBase . 'sinta.PNG',
                                'description' => 'Indonesian Journal Indexer',
                                'label' => 'Indexer'
                            ],
                            [
                                'name' => 'Mendeley',
                                'url' => 'https://www.mendeley.com/',
                                'background' => $pluginAssetBase . 'mendeley.png',
                                'description' => 'Reference Manager Tools : Making biliographic data easier',
                                'label' => 'Tools'
                            ],
                            [
                                'name' => 'Zotero',
                                'url' => 'https://www.zotero.org/',
                                'background' => $pluginAssetBase . 'zotero.png',
                                'description' => 'Reference Manager Tools : Making biliographic data easier',
                                'label' => 'Tools'
                            ],
                            [
                                'name' => 'VosViewer',
                                'url' => 'https://www.vosviewer.com/',
                                'background' => $pluginAssetBase . 'vosviewer.PNG',
                                'description' => 'VOSviewer is a software tool for constructing and visualizing bibliometric networks',
                                'label' => 'Tools'
                            ],
                            [
                                'name' => 'Pop',
                                'url' => 'https://harzing.com/resources/publish-or-perish',
                                'background' => $pluginAssetBase . 'pop.png',
                                'description' => 'Publish or Perish is a software program that retrieves and analyzes academic citations',
                                'label' => 'Tools'
                            ]
                        
                        ];


                            echo '<div style="display: flex; justify-content: space-around; flex-wrap: wrap;">';

                        foreach ($databases as $db) {
                            echo '<div class="card" style="width: 22%; margin: 10px; border-radius: 10px; overflow: hidden; box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1); background: #fff;">';
                            echo '<div class="card-header" style="height: 150px; background-image: url(' . $db['background'] . '); background-size: cover; background-position: center; position: relative;">';
                            if (isset($db['label'])) {
                                echo '<span style="position: absolute; top: 10px; left: 10px; background-color: #28a745; color: #fff; padding: 5px 10px; border-radius: 5px; font-size: 12px;">' . $db['label'] . '</span>';
                            }
                            echo '</div>';
                            echo '<div class="card-body" style="padding: 15px; text-align: center;">';
                            echo '<h3 style="font-size: 18px; font-weight: bold; margin: 0 0 10px;">' . $db['name'] . '</h3>';
                            echo '<p style="font-size: 14px; color: #555; margin: 0 0 10px;">' . $db['description'] . '</p>';
                            echo '<a href="' . $db['url'] . '" target="_blank" style="font-size: 14px; color: #007BFF; text-decoration: none;">Visit Website</a>';
                            echo '</div>';
                            echo '</div>';
                        }

                        echo '</div>';

                        break;



                        case 'my_card':
                            $qrcodePath = __DIR__ . DS . 'qrcode.min.js';

                            // Pastikan file ada sebelum digunakan
                            if (file_exists($qrcodePath)) {
                                $qrcodeUrl = str_replace(SB, SWB, $qrcodePath); // Ubah path lokal ke URL
                                echo '<script src="' . $qrcodeUrl . '"></script>';
                            } else {
                                echo '<!-- qrcode.min.js not found -->';
                            }


                                $backgroundcardPath = __DIR__ . DIRECTORY_SEPARATOR . 'background-card.png';
                                $backgroundStyle = '';

                                $plugin_dir = basename(dirname(realpath(__DIR__ . '/../membercard_opac.plugin.php')));

                                // Pastikan file ada sebelum digunakan
                                if (file_exists($backgroundcardPath)) {
                                    // Ubah path lokal ke URL yang sesuai
                                    $backgroundcardUrl = str_replace(
                                        DIRECTORY_SEPARATOR,
                                        '/',
                                        dirname($_SERVER['PHP_SELF']) . '/plugins/' . $plugin_dir . '/pages/background-card.png'
                                    );
                                    $backgroundStyle = 'background-image: url(\'' . $backgroundcardUrl . '\'); background-size: cover; background-position: center;';
                                } else {
                                    echo '<!-- background-card.png not found -->';
                                }

                                // Render kartu dengan background gambar
                                echo '<div id="card-container" class="card" style="width: 320px; margin: 0 auto; text-align: center; border-radius: 15px; overflow: hidden; box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2); background: #ffffff;">';

                                // Header dengan background setengah dan foto di tengah
                                echo '<div class="header" style="height: 150px; position: relative; ' . $backgroundStyle . '">';
                                echo '<div style="height: 50%; width: 100%; position: absolute; bottom: 0; left: 0;"></div>'; // Layer putih transparan di bagian bawah
                                echo '<img src="' . $member_image_url . '" alt="Member Photo" style="width: 100px; height: 100px; border-radius: 50%; border: 5px solid white; position: absolute; bottom: -50px; left: 50%; transform: translateX(-50%);">';
                                echo '</div>';

                                // Body
                                echo '<div class="body" style="padding: 60px 20px 20px; text-align: center;">';
                                echo '<h3 style="margin: 0px 0; font-size: 35px; font-weight: bold; color: #d39c03;">' . $short_name . '</h3>';
                                echo '<p style="margin: 5px 0; font-size: 14px; color: #777;"><strong>' . __('Member ID') . '</strong>: ' . $_SESSION['mid'] . '</p>';
                                echo '<p style="margin: 5px 0; font-size: 14px; color: #777;"><strong>' . __('Member Type') . '</strong>: ' . $_SESSION['m_member_type'] . '</p>';
                                echo '<p style="margin: 5px 0; font-size: 14px; color: #777;"><strong>' . __('Institution') . '</strong>: ' . $_SESSION['m_institution'] . '</p>';
                                echo '<center><div id="qrcode" style="margin-top: 15px;"></div></center>';
                                echo '</div>';

                                echo '<div class="card-footer" style="background: #6093c1; color: #fff; padding: 10px; font-size: 12px; font-weight: bold; text-shadow: 1px 1px 2px rgba(0,0,0,0.2);">';
                                echo ' ' . $sysconf['library_name'] ;
                                echo '</br>';
                                echo ' ' . $sysconf['library_subname'] ;
                                echo '</div>';

                                // Footer
                                echo '<div class="card-footer" style="background: #125571; color: #fff; padding: 10px; font-size: 12px; font-weight: bold; text-shadow: 1px 1px 2px rgba(0,0,0,0.2);">';
                                echo __('Expiry Date') . ': ' . $_SESSION['m_expire_date'];
                                echo '</div>';

                                echo '</div>';

                                // Fullscreen, Minimize, and Print Buttons
                                echo '<div style="text-align: center; margin-top: 20px;">';
                                echo '<button id="fullscreen-btn" style="padding: 10px 20px; font-size: 16px; color: #fff; background-color: #4CAF50; border: none; border-radius: 5px; cursor: pointer; margin-right: 10px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);">';
                                echo __('Fullscreen');
                                echo '</button>';
                                echo '<button id="minimize-btn" style="padding: 10px 20px; font-size: 16px; color: #fff; background-color: #f44336; border: none; border-radius: 5px; cursor: pointer; display: none; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);">';
                                echo __('Minimize');
                                echo '</button>';
                                echo '<button id="print-btn" style="padding: 10px 20px; font-size: 16px; color: #fff; background-color: #007bff; border: none; border-radius: 5px; cursor: pointer; margin-left: 10px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);">';
                                echo __('Print');
                                echo '</button>';
                                echo '</div>';

                                // QR Code and JavaScript for fullscreen and print
                                echo '<script>';
                                echo 'if (typeof QRCode !== "undefined") {';
                                echo 'var qrcode = new QRCode(document.getElementById("qrcode"), {'; // Membuat QR code
                                echo '    text: "' . $_SESSION['mid'] . '",';
                                echo '    width: 120,';
                                echo '    height: 120,';
                                echo '    colorDark: "#125571",';
                                echo '    colorLight: "#ffffff",';
                                echo '    correctLevel: QRCode.CorrectLevel.H';
                                echo '});';
                                echo '}';

                                // Fullscreen functionality
                                echo 'var fullscreenBtn = document.getElementById("fullscreen-btn");';
                                echo 'var minimizeBtn = document.getElementById("minimize-btn");';
                                echo 'var cardContainer = document.getElementById("card-container");';
                                echo 'fullscreenBtn.addEventListener("click", function() {';
                                echo '    if (cardContainer.requestFullscreen) {';
                                echo '        cardContainer.requestFullscreen();';
                                echo '    } else if (cardContainer.webkitRequestFullscreen) {';
                                echo '        cardContainer.webkitRequestFullscreen();';
                                echo '    } else if (cardContainer.msRequestFullscreen) {';
                                echo '        cardContainer.msRequestFullscreen();';
                                echo '    }';
                                echo '    fullscreenBtn.style.display = "none";';
                                echo '    minimizeBtn.style.display = "inline-block";';
                                echo '});';

                                // Exit fullscreen
                                echo 'minimizeBtn.addEventListener("click", function() {';
                                echo '    if (document.exitFullscreen) {';
                                echo '        document.exitFullscreen();';
                                echo '    } else if (document.webkitExitFullscreen) {';
                                echo '        document.webkitExitFullscreen();';
                                echo '    } else if (document.msExitFullscreen) {';
                                echo '        document.msExitFullscreen();';
                                echo '    }';
                                echo '    fullscreenBtn.style.display = "inline-block";';
                                echo '    minimizeBtn.style.display = "none";';
                                echo '});';

                                // Print functionality
                                echo 'var printBtn = document.getElementById("print-btn");';
                                echo 'printBtn.addEventListener("click", function() {';
                                echo '    var printWindow = window.open("", "_blank");';
                                echo '    printWindow.document.write("<html><head><title>' . __('Print Card') . '</title></head><body>");';
                                echo '    printWindow.document.write(document.getElementById("card-container").outerHTML);';
                                echo '    printWindow.document.write("</body></html>");';
                                echo '    printWindow.document.close();';
                                echo '    printWindow.print();';
                                echo '});';
                                echo '</script>';
                                break;
                        case 'usul_buku':
                            // Pastikan file ini tidak dapat diakses langsung
                            if (!defined('INDEX_AUTH')) {
                                die("cannot access this file directly");
                            } elseif (INDEX_AUTH != 1) {
                                die("cannot access this file directly");
                            }

                            // Cek apakah user sudah login
                            if (!$is_member_login) {
                                die("Please login to manage your book suggestions.");
                            }

                            // Jika form usulan baru dikirimkan
                            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_usulan'])) {
                                if (!\Volnix\CSRF\CSRF::validate($_POST)) {
                                    $_SESSION['info'] = [
                                        'status' => 'danger',
                                        'data' => 'Sesi formulir tidak valid atau sudah kedaluwarsa. Silakan coba lagi.'
                                    ];
                                    header('Location: ?p=member&sec=usul_buku');
                                    exit();
                                }

                                $nama_lengkap = $_SESSION['m_name'];
                                $nomor_anggota = $_SESSION['mid'];
                                $institution = $_SESSION['m_institution'];
                                $kontak = $_SESSION['m_email'];
                                $judul_buku = trim($_POST['judul_buku'] ?? '');
                                $pengarang = trim($_POST['pengarang'] ?? '');
                                $tahun_terbit = trim($_POST['tahun_terbit'] ?? '');
                                $tahun_terbit = $tahun_terbit !== '' ? $tahun_terbit : null;
                                $penerbit = trim($_POST['penerbit'] ?? '');
                                $isbn = trim($_POST['isbn'] ?? '');
                                $allowed_categories = ['Fiksi', 'Non-Fiksi', 'Buku Pelajaran', 'Referensi', 'Lainnya'];
                                $allowed_formats = ['Buku Cetak', 'Buku Digital (e-Book)', 'Audio Book'];
                                $posted_categories = isset($_POST['kategori']) && is_array($_POST['kategori'])
                                    ? array_filter($_POST['kategori'], 'is_string') : [];
                                $posted_formats = isset($_POST['format']) && is_array($_POST['format'])
                                    ? array_filter($_POST['format'], 'is_string') : [];
                                $kategori = implode(', ', array_values(array_intersect($allowed_categories, $posted_categories)));
                                $format = implode(', ', array_values(array_intersect($allowed_formats, $posted_formats)));
                                $bahasa = trim($_POST['bahasa'] ?? '');
                                $harga = trim($_POST['harga'] ?? '');
                                $tautan = trim($_POST['tautan'] ?? '');
                                $alasan = trim($_POST['alasan'] ?? '');

                                if (
                                    $judul_buku === '' || $pengarang === '' || $tahun_terbit === null ||
                                    $penerbit === '' || $isbn === '' || $kategori === '' || $format === '' ||
                                    $bahasa === '' || $harga === '' || $tautan === '' || $alasan === ''
                                ) {
                                    $_SESSION['info'] = [
                                        'status' => 'danger',
                                        'data' => 'Semua kolom usulan buku wajib diisi dan minimal satu Kategori serta Format harus dipilih.'
                                    ];
                                    header('Location: ?p=member&sec=usul_buku');
                                    exit();
                                }
                                if ($tahun_terbit !== null && (
                                    !preg_match('/^\d{4}$/', $tahun_terbit) ||
                                    (int) $tahun_terbit < 1901 ||
                                    (int) $tahun_terbit > 2155
                                )) {
                                    $_SESSION['info'] = [
                                        'status' => 'danger',
                                        'data' => 'Tahun terbit harus berada antara 1901 dan 2155, sesuai format YEAR pada database.'
                                    ];
                                    header('Location: ?p=member&sec=usul_buku');
                                    exit();
                                }
                                $url_scheme = strtolower((string) parse_url($tautan, PHP_URL_SCHEME));
                                if (!filter_var($tautan, FILTER_VALIDATE_URL) || !in_array($url_scheme, ['http', 'https'], true)) {
                                    $_SESSION['info'] = [
                                        'status' => 'danger',
                                        'data' => 'Tautan buku harus berupa alamat URL yang valid, misalnya https://example.com/buku.'
                                    ];
                                    header('Location: ?p=member&sec=usul_buku');
                                    exit();
                                }
                                $length_limits = [
                                    'Judul buku' => [$judul_buku, 255],
                                    'Pengarang' => [$pengarang, 255],
                                    'Penerbit' => [$penerbit, 255],
                                    'ISBN' => [$isbn, 20],
                                    'Bahasa' => [$bahasa, 50],
                                    'Harga' => [$harga, 50]
                                ];
                                foreach ($length_limits as $field_name => $limit_data) {
                                    $value_length = function_exists('mb_strlen') ? mb_strlen($limit_data[0]) : strlen($limit_data[0]);
                                    if ($value_length > $limit_data[1]) {
                                        $_SESSION['info'] = [
                                            'status' => 'danger',
                                            'data' => $field_name . ' terlalu panjang (maksimal ' . $limit_data[1] . ' karakter).'
                                        ];
                                        header('Location: ?p=member&sec=usul_buku');
                                        exit();
                                    }
                                }

                                // Cek apakah sedang melakukan edit
                                if (isset($_POST['edit_id']) && !empty($_POST['edit_id'])) {
                                    $edit_id = intval($_POST['edit_id']);
                                    $sql = "UPDATE `usulan_buku`
                                            SET `judul_buku` = ?, `pengarang` = ?, `tahun_terbit` = ?, `penerbit` = ?, `isbn` = ?, `kategori` = ?, `format` = ?, `bahasa` = ?, `harga` = ?, `tautan` = ?, `alasan` = ?
                                            WHERE `id` = ? AND `nomor_anggota` = ? AND (`tanggapan` IS NULL OR `tanggapan` = '')";
                                    $params = [
                                        $judul_buku, $pengarang, $tahun_terbit, $penerbit, $isbn, $kategori, $format, $bahasa, $harga, $tautan, $alasan, $edit_id, $nomor_anggota
                                    ];
                                    $success_message = "Usulan buku berhasil diperbarui.";
                                } else {
                                    $sql = "INSERT INTO `usulan_buku`
                                            (`nama_lengkap`, `nomor_anggota`, `institution`, `kontak`, `judul_buku`, `pengarang`, `tahun_terbit`, `penerbit`, `isbn`, `kategori`, `format`, `bahasa`, `harga`, `tautan`, `alasan`, `tanggal_usulan`)
                                            VALUES 
                                            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                                    $params = [
                                        $nama_lengkap, $nomor_anggota, $institution, $kontak, $judul_buku, $pengarang, $tahun_terbit, $penerbit, $isbn, $kategori, $format, $bahasa, $harga, $tautan, $alasan
                                    ];
                                    $success_message = "Usulan buku berhasil dikirim.";
                                }

                                try {
                                    $stmt = DB::getInstance()->prepare($sql);
                                    if (!$stmt || !$stmt->execute($params)) {
                                        $error_info = $stmt ? $stmt->errorInfo() : [];
                                        throw new RuntimeException($error_info[2] ?? 'Query database tidak berhasil dijalankan.');
                                    }
                                    if ($stmt->rowCount() < 1) {
                                        throw new RuntimeException(isset($edit_id)
                                            ? 'Usulan tidak ditemukan, sudah ditanggapi, atau tidak mengalami perubahan.'
                                            : 'Database tidak menambahkan baris usulan buku.');
                                    }
                                    $_SESSION['info'] = [
                                        'status' => 'success',
                                        'data' => $success_message
                                    ];
                                } catch (Throwable $e) {
                                    error_log('Member card plugin - gagal menyimpan usulan buku: ' . $e->getMessage());
                                    $_SESSION['info'] = [
                                        'status' => 'danger',
                                        'data' => 'Gagal menyimpan data. Silakan coba lagi.'
                                    ];
                                }

                                header('Location: ?p=member&sec=usul_buku');
                                exit();
                            }

                            // Penghapusan harus melalui POST dan dilindungi CSRF.
                            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_usulan'], $_POST['delete_id'])) {
                                if (!\Volnix\CSRF\CSRF::validate($_POST)) {
                                    $_SESSION['info'] = [
                                        'status' => 'danger',
                                        'data' => 'Sesi formulir tidak valid atau sudah kedaluwarsa. Silakan coba lagi.'
                                    ];
                                    header('Location: ?p=member&sec=usul_buku');
                                    exit();
                                }
                                $delete_id = filter_var($_POST['delete_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                                $nomor_anggota = $_SESSION['mid'];
                                $sql = "DELETE FROM usulan_buku WHERE id = ? AND nomor_anggota = ? AND (tanggapan IS NULL OR tanggapan = '')";
                                try {
                                    if ($delete_id === false) {
                                        throw new RuntimeException('ID usulan tidak valid.');
                                    }
                                    $stmt = DB::getInstance()->prepare($sql);
                                    if (!$stmt || !$stmt->execute([$delete_id, $nomor_anggota]) || $stmt->rowCount() < 1) {
                                        throw new RuntimeException('Usulan tidak ditemukan, bukan milik anggota, atau sudah ditanggapi.');
                                    }
                                    $_SESSION['info'] = [
                                        'status' => 'success',
                                        'data' => 'Usulan buku berhasil dihapus.'
                                    ];
                                } catch (Throwable $e) {
                                    error_log('Member card plugin - gagal menghapus usulan buku: ' . $e->getMessage());
                                    $_SESSION['info'] = [
                                        'status' => 'danger',
                                        'data' => 'Gagal menghapus usulan buku. Silakan coba lagi.'
                                    ];
                                }
                                header('Location: ?p=member&sec=usul_buku');
                                exit();
                            }

                            // Halaman usulan buku
                            if ($section === 'usul_buku') {
                                echo '<h2>Usulan Buku</h2>';
                                echo isset($_SESSION['info']) ? '<div class="alert alert-' . $_SESSION['info']['status'] . '">' . $_SESSION['info']['data'] . '</div>' : '';

                                // Form usulan buku
                                $edit_data = null;
                                if (isset($_GET['edit_id'])) {
                                    $edit_id = intval($_GET['edit_id']);
                                    $nomor_anggota = $_SESSION['mid'];
                                    $sql = "SELECT * FROM usulan_buku WHERE id = ? AND nomor_anggota = ? AND (tanggapan IS NULL OR tanggapan = '')";
                                    try {
                                        $stmt = DB::getInstance()->prepare($sql);
                                        $stmt->execute([$edit_id, $nomor_anggota]);
                                        $edit_data = $stmt->fetch(PDO::FETCH_ASSOC);
                                    } catch (Throwable $e) {
                                        error_log('Member card plugin - gagal mengambil usulan buku: ' . $e->getMessage());
                                        echo '<div class="alert alert-danger">Data usulan tidak dapat dibuka. Nonaktifkan lalu aktifkan kembali plugin untuk menjalankan migration database.</div>';
                                    }
                                }

                                echo '<form id="book-suggestion-form" method="POST" action="?p=member&sec=usul_buku">';
                                echo \Volnix\CSRF\CSRF::getHiddenInputString();
                            if ($edit_data) {
                                echo '<input type="hidden" name="edit_id" value="' . htmlspecialchars($edit_data['id']) . '">';
                            }

                                echo '<div class="form-container">';

                                // Kolom pertama dan kedua
                                echo '<div class="form-group">';
                                echo '<label>Judul Buku: <span aria-hidden="true">*</span></label>';
                                echo '<input type="text" name="judul_buku" class="form-control" maxlength="255" value="' . htmlspecialchars($edit_data['judul_buku'] ?? '') . '" required>';
                                echo '</div>';

                                echo '<div class="form-group">';
                                echo '<label>Pengarang: <span aria-hidden="true">*</span></label>';
                                echo '<input type="text" name="pengarang" class="form-control" maxlength="255" value="' . htmlspecialchars($edit_data['pengarang'] ?? '') . '" required>';
                                echo '</div>';

                                // Kolom ketiga dan keempat
                                echo '<div class="form-group">';
                                echo '<label>Tahun Terbit: <span aria-hidden="true">*</span></label>';
                                echo '<input type="number" name="tahun_terbit" class="form-control" min="1901" max="2155" placeholder="Contoh: 2024" value="' . htmlspecialchars($edit_data['tahun_terbit'] ?? '') . '" required>';
                                echo '</div>';

                                echo '<div class="form-group">';
                                echo '<label>Penerbit: <span aria-hidden="true">*</span></label>';
                                echo '<input type="text" name="penerbit" class="form-control" maxlength="255" value="' . htmlspecialchars($edit_data['penerbit'] ?? '') . '" required>';
                                echo '</div>';

                                // Kolom kelima dan keenam
                                echo '<div class="form-group">';
                                echo '<label>ISBN: <span aria-hidden="true">*</span></label>';
                                echo '<input type="text" name="isbn" class="form-control" maxlength="20" value="' . htmlspecialchars($edit_data['isbn'] ?? '') . '" required>';
                                echo '</div>';

                                echo '<div class="form-group">';
                                echo '<label>Kategori: <span aria-hidden="true">*</span></label>';
                                $categories = ['Fiksi', 'Non-Fiksi', 'Buku Pelajaran', 'Referensi', 'Lainnya'];
                                foreach ($categories as $category) {
                                    $checked = isset($edit_data) && in_array($category, explode(', ', $edit_data['kategori'] ?? '')) ? 'checked' : '';
                                    echo '<label><input type="checkbox" name="kategori[]" value="' . $category . '" ' . $checked . '> ' . $category . '</label>';
                                }
                                echo '</div>';

                                // Format buku
                                echo '<div class="form-group">';
                                echo '<label>Jenis Format Buku: <span aria-hidden="true">*</span></label>';
                                $formats = ['Buku Cetak', 'Buku Digital (e-Book)', 'Audio Book'];
                                foreach ($formats as $format) {
                                    $checked = isset($edit_data) && in_array($format, explode(', ', $edit_data['format'] ?? '')) ? 'checked' : '';
                                    echo '<label><input type="checkbox" name="format[]" value="' . $format . '" ' . $checked . '> ' . $format . '</label>';
                                }
                                echo '</div>';

                                // Kolom ketujuh dan kedelapan
                                echo '<div class="form-group">';
                                echo '<label>Bahasa: <span aria-hidden="true">*</span></label>';
                                echo '<input type="text" name="bahasa" class="form-control" maxlength="50" value="' . htmlspecialchars($edit_data['bahasa'] ?? '') . '" required>';
                                echo '</div>';

                                echo '<div class="form-group">';
                                echo '<label>Harga: <span aria-hidden="true">*</span></label>';
                                echo '<input type="text" name="harga" class="form-control" maxlength="50" value="' . htmlspecialchars($edit_data['harga'] ?? '') . '" required>';
                                echo '</div>';

                                // Kolom kesembilan (full-width)
                                echo '<div class="form-group-full">';
                                echo '<label>Tautan: <span aria-hidden="true">*</span></label>';
                                echo '<input type="url" name="tautan" class="form-control" placeholder="https://..." value="' . htmlspecialchars($edit_data['tautan'] ?? '') . '" required>';
                                echo '</div>';

                                echo '<div class="form-group-full">';
                                echo '<label>Alasan: <span aria-hidden="true">*</span></label>';
                                echo '<textarea name="alasan" class="form-control" required>' . htmlspecialchars($edit_data['alasan'] ?? '') . '</textarea>';
                                echo '</div>';

                                // Tombol submit
                                echo '<div class="form-group-full">';
                                echo '<button type="submit" name="submit_usulan" class="btn btn-primary">Simpan</button>';
                                echo '</div>';

                                echo '</div>'; // Tutup .form-container
                                echo '</form>';
                                echo '<script>
                                    (function () {
                                        var form = document.getElementById("book-suggestion-form");
                                        if (!form) return;
                                        function validateGroup(name, message) {
                                            var fields = form.querySelectorAll("input[name=\\\"" + name + "[]\\\"]");
                                            var selected = Array.prototype.some.call(fields, function (field) { return field.checked; });
                                            if (fields.length) fields[0].setCustomValidity(selected ? "" : message);
                                            return selected;
                                        }
                                        form.addEventListener("change", function () {
                                            validateGroup("kategori", "Pilih minimal satu kategori.");
                                            validateGroup("format", "Pilih minimal satu format buku.");
                                        });
                                        form.addEventListener("submit", function (event) {
                                            var validCategory = validateGroup("kategori", "Pilih minimal satu kategori.");
                                            var validFormat = validateGroup("format", "Pilih minimal satu format buku.");
                                            if (!validCategory || !validFormat) {
                                                event.preventDefault();
                                                form.reportValidity();
                                            }
                                        });
                                    }());
                                </script>';


                                // Tampilkan daftar usulan pengguna
                                echo '<br><hr><h3>Daftar Usulan Anda</h3>';
                                $nomor_anggota = $_SESSION['mid'];
                                $sql = "SELECT * FROM usulan_buku WHERE nomor_anggota = ? ORDER BY tanggal_usulan DESC";
                                try {
                                    $stmt = DB::getInstance()->prepare($sql);
                                    $stmt->execute([$nomor_anggota]);
                                    $usulan_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                } catch (Throwable $e) {
                                    error_log('Member card plugin - gagal menampilkan daftar usulan buku: ' . $e->getMessage());
                                    echo '<div class="alert alert-danger">Daftar usulan tidak dapat dimuat. Nonaktifkan lalu aktifkan kembali plugin untuk menjalankan migration database.</div>';
                                    $usulan_list = [];
                                }

                                if ($usulan_list) {
                                    echo '<table class="table">';
                                    echo '<thead><tr><th>Judul Buku</th><th>Tanggal Usulan</th><th>Tanggapan</th><th>Aksi</th></tr></thead><tbody>';
                                    foreach ($usulan_list as $usulan) {
                                        echo '<tr>';
                                        echo '<td>' . htmlspecialchars($usulan['judul_buku']) . '</td>';
                                        echo '<td>' . htmlspecialchars($usulan['tanggal_usulan']) . '</td>';
                                        echo '<td>' . (!empty($usulan['tanggapan']) ? htmlspecialchars($usulan['tanggapan']) : 'Sedang dalam kajian') . '</td>';
                                        echo '<td>';
                                        
                                        // Periksa apakah kolom "tanggapan" sudah terisi
                                        if (empty($usulan['tanggapan'])) {
                                            echo '<a href="?p=member&sec=usul_buku&edit_id=' . (int) $usulan['id'] . '" class="btn btn-warning btn-sm">Edit</a> ';
                                            echo '<form method="POST" action="?p=member&sec=usul_buku" style="display:inline" onsubmit="return confirm(\'Yakin ingin menghapus?\')">';
                                            echo \Volnix\CSRF\CSRF::getHiddenInputString();
                                            echo '<input type="hidden" name="delete_id" value="' . (int) $usulan['id'] . '">';
                                            echo '<button type="submit" name="delete_usulan" class="btn btn-danger btn-sm">Delete</button>';
                                            echo '</form>';
                                        } else {
                                            echo '<span class="text-muted">Tidak dapat diedit atau dihapus</span>';
                                        }

                                        echo '</td>';
                                        echo '</tr>';
                                    }
                                    echo '</tbody></table>';
                                } else {
                                    echo '<p>Anda belum mengusulkan buku.</p>';
                                }

                            }
                            break;
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        $(document).ready(function () {
                $('.clearAll').click(function (evt) {
                    evt.preventDefault();
                    var anchor = $(this);
                    // get anchor href
                    var aHREF = anchor.attr('href');
                    var postData = anchor.attr('postdata');
                    if (confirm('Clear your title(s) basket?')) {
                        // send ajax
                        $.ajax({
                            type: 'POST',
                            url: aHREF, cache: false, data: postData, async: false,
                            success: function (ajaxRespond) {
                                alert('Basket data cleared!');
                                window.location.href = aHREF;
                            }
                        });
                    }
                });

                $('.clearOne').click(function (evt) {
                    evt.preventDefault();
                    var basketForm = $('#memberBasketListForm');
                    var basketData = basketForm.serialize() + '&basketRemove=1';
                    // get anchor href
                    var basketAction = basketForm.attr('action');
                    if (confirm('Remove selected title(s) from basket?')) {
                        // send ajax
                        $.ajax({
                            type: 'POST',
                            url: basketAction, cache: false, data: basketData, async: false,
                            success: function (ajaxRespond) {
                                alert('Selected basket data removed!');
                                window.location.href = 'index.php?p=member&sec=title_basket';
                            }
                        });
                    }
                });

                $('.reserve').click(function (evt) {
                    evt.preventDefault();
                    var anchor = $(this);
                    // get anchor href
                    var aHREF = anchor.attr('href');
                    // set alert to wait
                    $('#info').html('<div class="alert alert-info"><?= __('Please wait. your reservation is being sent') ?>...</div>');
                    // send ajax
                    $.ajax({
                        type: 'POST',
                        url: aHREF, cache: false, data: 'sendReserve=1', async: false,
                        success: function (ajaxRespond) {
                            console.log(ajaxRespond)

                            <?php if ($sysconf['reserve_direct_database'] ?? false): ?>

                                if(Array.isArray(ajaxRespond)) {

                                    for (let i = 0; i < ajaxRespond.length; i++) {
                                        const element = ajaxRespond[i];
                                        let message = element.message ?? '<?= __('Reservation request sent') ?>';
                                        if(element.status == 'ERROR') {
                                            toastr.error(message)
                                        } else {
                                            toastr.success(message)
                                            setTimeout(() => window.location.href = '?p=member&sec=title_basket', 2500);
                                        }
                                    }

                                } else {
                                    let message = ajaxRespond.message ?? '<?= __('Reservation request sent') ?>';
                                    if(ajaxRespond.status == 'ERROR') {
                                        toastr.error(message)
                                    } else {
                                        toastr.success(message)
                                        setTimeout(() => window.location.href = '?p=member&sec=title_basket', 2500);
                                    }
                                }

                            <?php else: ?>
                                toastr.success('<?= __('Reservation e-mail sent') ?>');
                                setTimeout(() => {
                                    window.location.href = aHREF; 
                                }, 5000);
                                
                            <?php endif ?>
                        }
                    });
                });
                
            }
        );
    </script>
<?php else: ?>
    <div>
        <div class="tagline"><?php echo __('Library Member Login'); ?></div>
        <?php
        if (isset($_GET['captchaInvalid']) && $_GET['captchaInvalid'] === 'true') {
            echo '<div class="errorBox alert alert-danger">' . __('Wrong Captcha Code entered, Please write the right code!') . '</div>';
        }
        ?>
        <div class="loginInfo"><?php echo __('Please insert your member ID and password given by library system administrator. If you are library\'s member and don\'t have a password yet, please contact library staff.'); ?></div>
        <div class="loginInfo">
            <form action="index.php?p=member&destination=<?= urlencode($_GET['destination'] ?? '') ?>" method="post">
                <div class="fieldLabel"><?php echo __('Member ID'); ?></div>
                <div class="login_input"><input class="form-control" type="text" name="memberID"
                                                placeholder="Enter member ID" required/></div>
                <div class="fieldLabel marginTop"><?php echo __('Password'); ?></div>
                <div class="login_input"><input class="form-control" type="password" name="memberPassWord"
                                                placeholder="Enter password" required autocomplete="off"/></div>
                <?= \Volnix\CSRF\CSRF::getHiddenInputString() ?>
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']??'' ?>">
                <!-- Captcha in form - start -->
                <div>
                    <?php if ($sysconf['captcha']['member']['enable']) { ?>
                        <?php if ($sysconf['captcha']['member']['type'] == "recaptcha") { ?>
                            <div class="captchaMember">
                                <?php
                                require_once LIB . $sysconf['captcha']['member']['folder'] . '/' . $sysconf['captcha']['member']['incfile'];
                                $publickey = $sysconf['captcha']['member']['publickey'];
                                echo recaptcha_get_html($publickey);
                                ?>
                            </div>
                            <?php
                        } elseif ($sysconf['captcha']['member']['type'] == "others") {
                            # other captcha implementations
                        }
                    } ?>
                </div>
                <!-- Captcha in form - end -->
                <input type="submit" name="logMeIn" value="<?php echo __('Login'); ?>" class="memberButton"/>
            </form>
        </div>
    </div>
<?php endif; ?>
