/* phasync extension
 *
 * phasync\ext\Suspension (suspension.c) — how a blocking call in a fiber reaches
 *         an event loop. A loop opts its fibers in with Suspension::manage(). The
 *         tcp/unix/ssl transports are re-registered, and the process, sleep, DNS,
 *         file and filesystem functions, stream_select()/socket_select() and
 *         friends overridden at request start; every descriptor-backed stream is
 *         wrapped as it is created (plus STDIN/STDOUT/STDERR and any fds inherited
 *         before load). The wrappers are inert outside a managed fiber: a wrapped
 *         stream then behaves exactly like an unwrapped one. In one, a would-block
 *         suspends the fiber and throws a Suspension out of the resume() that ran
 *         it; Suspension::poll() — the loop's one blocking call — finds it ready
 *         when it may continue: descriptors through one-shot epoll registrations,
 *         thread-pool tasks through a queue and an eventfd, timeouts by deadline.
 *         Resumed, the op finishes the way native PHP does, its native timeout
 *         included. Regular files, DNS and the FIFO open() rendezvous run on
 *         worker threads (not readiness-pollable).
 */

#ifdef __APPLE__
# define _DARWIN_UNLIMITED_SELECT 1   /* select() past FD_SETSIZE (the poller's select mode) */
#endif
#ifdef HAVE_CONFIG_H
# include "config.h"
#endif

#include "phasync_php.h"
#include "phasync_arginfo.h"

/* phasync.c is one translation unit; suspension/ is another (see suspension/suspension.h),
 * and scope/scope.c a third. */

/* Scope: bundled fiber-interop/ext-scope (scope/scope.c, a separate translation
 * unit, compiled in via config.m4). phasync drives its module lifecycle itself
 * instead of registering a second module_registry entry (unsafe while
 * zend_startup_modules() is iterating it): if a standalone "scope" extension (or,
 * in a future PHP, a core Scope class) is already present, phasync yields to it
 * and does nothing; otherwise phasync starts the bundled copy under its own
 * module_number. ZEND_MOD_OPTIONAL("scope") in phasync's deps (see
 * phasync_module_entry below) makes a standalone scope MINIT first regardless of
 * php.ini order. */
extern zend_module_entry scope_module_entry;
extern zend_module_entry phasync_module_entry;
static bool phasync_scope_bundled;

static bool phasync_scope_elsewhere(void)
{
	return zend_hash_str_exists(&module_registry, "scope", sizeof("scope") - 1)
		|| zend_hash_str_exists(CG(class_table), "scope", sizeof("scope") - 1);
}

static PHP_MINIT_FUNCTION(phasync)
{
#if defined(ZTS) && defined(COMPILE_DL_PHASYNC)
	ZEND_TSRMLS_CACHE_UPDATE();   /* this thread's globals, before the first CG()/EG() */
#endif
	/* dl() or FPM's php_admin_value[extension]: after startup, too late for the
	 * observers, the zend_extension and the hooks MINIT installs (issue #9) */
	if (php_get_module_initialized()) {
		EG(current_module)->module_started = 0;   /* no MSHUTDOWN for what never started */
		zend_error(E_CORE_ERROR, "phasync cannot be loaded after startup (dl() or php_admin_value[extension]); "
			"load it with extension=phasync.so in php.ini, or with -d extension= on the php/php-fpm command line");
		return FAILURE;
	}
	if (phasync_scope_elsewhere()) {
		phasync_scope_bundled = false;
	} else {
		if (scope_module_entry.globals_size) {
#ifdef ZTS
			ts_allocate_id(scope_module_entry.globals_id_ptr, scope_module_entry.globals_size,
				(ts_allocate_ctor) scope_module_entry.globals_ctor, (ts_allocate_dtor) scope_module_entry.globals_dtor);
#else
			scope_module_entry.globals_ctor(scope_module_entry.globals_ptr);
#endif
		}
		if (scope_module_entry.module_startup_func(type, module_number) == FAILURE) {
			return FAILURE;
		}
		phasync_scope_bundled = true;
	}
	if (phasync_susp_module_startup(type, module_number) == FAILURE) {
		return FAILURE;
	}
	return SUCCESS;
}

static PHP_MINFO_FUNCTION(phasync)
{
	php_info_print_table_start();
	php_info_print_table_row(2, "phasync support", "enabled");
	php_info_print_table_row(2, "version", PHP_PHASYNC_VERSION);
	phasync_susp_info();
	if (phasync_scope_bundled) {
		char buf[64];

		snprintf(buf, sizeof(buf), "bundled ext-scope %s", scope_module_entry.version);
		php_info_print_table_row(2, "Scope", buf);
	} else if (zend_hash_str_exists(&module_registry, "scope", sizeof("scope") - 1)) {
		php_info_print_table_row(2, "Scope", "provided by the scope extension");
	} else {
		php_info_print_table_row(2, "Scope", "provided by PHP");
	}
	php_info_print_table_end();
	if (phasync_scope_bundled) {
		scope_module_entry.info_func(&phasync_module_entry);
	}
}

static PHP_MSHUTDOWN_FUNCTION(phasync)
{
	if (phasync_scope_bundled) {
		scope_module_entry.module_shutdown_func(type, module_number);
		if (scope_module_entry.globals_size) {
#ifdef ZTS
			if (*scope_module_entry.globals_id_ptr) {
				ts_free_id(*scope_module_entry.globals_id_ptr);
			}
#else
			if (scope_module_entry.globals_dtor) {
				scope_module_entry.globals_dtor(scope_module_entry.globals_ptr);
			}
#endif
		}
	}
	phasync_susp_module_shutdown();
	return SUCCESS;
}

/* ---- request startup and shutdown ----------------------------------------- */

static PHP_RINIT_FUNCTION(phasync)
{
#if defined(ZTS) && defined(COMPILE_DL_PHASYNC)
	ZEND_TSRMLS_CACHE_UPDATE();   /* this thread's globals, before the first CG()/EG() */
#endif
	if (phasync_scope_bundled) {
		scope_module_entry.request_startup_func(type, module_number);
	}

	phasync_susp_request_startup(module_number);
	return SUCCESS;
}

static PHP_RSHUTDOWN_FUNCTION(phasync)
{
	phasync_susp_request_shutdown();
	if (phasync_scope_bundled) {
		scope_module_entry.request_shutdown_func(type, module_number);
	}
	return SUCCESS;
}

static ZEND_MODULE_POST_ZEND_DEACTIVATE_D(phasync)
{
	phasync_susp_post_deactivate();
	return SUCCESS;
}

static const zend_module_dep phasync_deps[] = {
	ZEND_MOD_OPTIONAL("scope")
	ZEND_MOD_END
};

zend_module_entry phasync_module_entry = {
	STANDARD_MODULE_HEADER_EX, NULL, phasync_deps,
	"phasync",
	ext_functions,
	PHP_MINIT(phasync),
	PHP_MSHUTDOWN(phasync),
	PHP_RINIT(phasync),
	PHP_RSHUTDOWN(phasync),
	PHP_MINFO(phasync),
	PHP_PHASYNC_VERSION,
	NO_MODULE_GLOBALS,
	ZEND_MODULE_POST_ZEND_DEACTIVATE_N(phasync),
	STANDARD_MODULE_PROPERTIES_EX
};

#ifdef COMPILE_DL_PHASYNC
# ifdef ZTS
ZEND_TSRMLS_CACHE_DEFINE()
# endif
ZEND_GET_MODULE(phasync)
#endif
