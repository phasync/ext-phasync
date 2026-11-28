/* The name php-src looks for when phasync is built into PHP (ext/phasync, --enable-phasync):
 * main/internal_functions.c includes it and registers phpext_phasync_ptr. */
#ifndef PHP_PHASYNC_H
#define PHP_PHASYNC_H

#include "php.h"

extern zend_module_entry phasync_module_entry;
#define phpext_phasync_ptr &phasync_module_entry

#endif /* PHP_PHASYNC_H */
