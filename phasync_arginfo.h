/* This is a generated file, edit the .stub.php file instead.
 * Stub hash: 919e9cd34b20cab9229ae40cab21b0f1ccdc47f8 */

/* Hand-maintained: never regenerate it with gen_stub (PHP 8.3 has no frameless
 * infos in ZEND_RAW_FENTRY, PHASYNC_RAW_FENTRY adapts). */
#if PHP_VERSION_ID >= 80400
# define PHASYNC_RAW_FENTRY ZEND_RAW_FENTRY
#else
# define PHASYNC_RAW_FENTRY(zend_name, name, arg_info, flags, frameless_infos, doc) ZEND_RAW_FENTRY(zend_name, name, arg_info, flags)
#endif

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_phasync_ext_io_stats, 0, 0, IS_ARRAY, 0)
ZEND_END_ARG_INFO()

ZEND_FUNCTION(phasync_ext_io_stats);

static const zend_function_entry ext_functions[] = {
	PHASYNC_RAW_FENTRY(ZEND_NS_NAME("phasync\\ext", "io_stats"), zif_phasync_ext_io_stats, arginfo_phasync_ext_io_stats, 0, NULL, NULL)
	ZEND_FE_END
};
