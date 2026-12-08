<?php

class LanguageLoader
{
    /*
    function initialize() {
        $ci =& get_instance();
        $ci->load->helper('language');
        $ci->lang->load('message', 'english');
    }
*/
    public function initialize()
    {
        $ci = &get_instance();

        // Not every controller starts a session (the platform console does not),
        // and the language choice lives in the session. Without one, skip rather
        // than fatal on a null property.
        if (!isset($ci->session) || !is_object($ci->session)) {
            return;
        }

        $ci->load->helper('language');

        // English is always the source/fallback pack.
        $ci->lang->load('message', 'english');

        $allowed = array('english', 'french', 'arabic');
        $site_lang = $ci->session->userdata('site_lang');
        $site_lang = in_array($site_lang, $allowed, true) ? $site_lang : 'english';

        if ($site_lang !== 'english') {
            $ci->lang->load('message', $site_lang);
        }
    }
}
