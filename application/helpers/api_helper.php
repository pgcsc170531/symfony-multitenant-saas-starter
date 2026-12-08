<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — API response helper
 * -----------------------------------------------------------------------
 * Every AJAX (JSON) endpoint MUST use this helper so the response shape
 * stays identical across the whole application.
 *
 * Shape:
 * {
 *   "success":  true|false,
 *   "message":  "Human readable message",
 *   "data":     { } | null,
 *   "redirect": "optional URL" | null
 * }
 *
 * Usage inside a controller method:
 *
 *   $this->load->helper('api');
 *   api_response(true, 'Saved', array('id' => $new_id), null);
 *   return; // ALWAYS return after api_response()
 */

if (!function_exists('api_response')) {
    /**
     * Output the standard JSON response and end the request.
     *
     * @param bool        $success
     * @param string      $message
     * @param mixed       $data
     * @param string|null $redirect
     */
    function api_response($success = true, $message = '', $data = null, $redirect = null)
    {
        $CI = &get_instance();

        $CI->output
            ->set_content_type('application/json')
            ->set_status_header(200)
            ->set_output(json_encode(array(
                'success'  => (bool) $success,
                'message'  => (string) $message,
                'data'     => $data,
                'redirect' => $redirect,
            )));
    }
}

if (!function_exists('api_requested')) {
    /**
     * Detect whether the current request expects a JSON response.
     * Controllers keep the same method name but branch to JSON when
     * this returns TRUE, otherwise they keep the legacy redirect flow.
     *
     * @return bool
     */
    function api_requested()
    {
        $CI = &get_instance();

        if ($CI->input->is_ajax_request()) {
            return true;
        }

        $requested_with = $CI->input->get_request_header('X-Requested-With', true);

        return (is_string($requested_with) && strtolower($requested_with) === 'xmlhttprequest');
    }
}

if (!function_exists('api_input')) {
    /**
     * Read one value from JSON body or standard POST, stripped of tags.
     * New Alpine fetch() forms post JSON; legacy forms post urlencoded.
     *
     * @param string $key
     * @param bool   $strip_tags
     * @return mixed
     */
    function api_input($key, $strip_tags = true)
    {
        $CI = &get_instance();

        $raw  = $CI->input->raw_input_stream;
        $json = json_decode($raw, true);

        if (is_array($json) && array_key_exists($key, $json)) {
            $value = $json[$key];
        } else {
            $value = $CI->input->post($key);

            // Fallback to the query string. The AJAX helper mirrors scalar
            // params there, and some hosts/redirects drop the POST body.
            if ($value === null || $value === false || $value === '') {
                $get = $CI->input->get($key);
                if ($get !== null && $get !== false && $get !== '') {
                    $value = $get;
                }
            }
        }

        if ($strip_tags && is_string($value)) {
            $value = strip_tags($value);
        }

        return $value;
    }
}
