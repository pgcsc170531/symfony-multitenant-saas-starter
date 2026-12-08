<?php
    defined('BASEPATH') or exit('No direct script access allowed');

class LangSwitch extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('session');
        $this->load->helper('url');
    }

    public function switchLanguage($language = '')
    {
        $allowed = array('english', 'french', 'arabic');
        $language = in_array($language, $allowed, true) ? $language : 'english';

        $this->session->set_userdata('site_lang', $language);

        $referrer = $this->input->server('HTTP_REFERER');
        if (!empty($referrer)) {
            redirect($referrer);
        }

        redirect(base_url());
    }
}
