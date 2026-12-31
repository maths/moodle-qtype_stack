Basic functions for handling language-packs for contrib libraries that have not yet or might
never start using the `castext("[[commonstring/]]")` mechanisms and STACKs Moodle language
system. Some cases like databases of names of chemicals or some such, might not be sensible to
include in the Moodle AMOS system so one might use this library to allow contrib libraries to
work with loadable language packs of their own.

This mechanism is built on top of the `contrib_data_libs` logic, if you have other data to deal
with look at it.

The general idea is that one asks "language strings" by a key and the system picks the language
variant to use as well as it can. One can then load "language-packs" additional definitions of
those "strings" for various languages and should the question happen to run in such a language
the logic would provide a matching "string". In the context of this logic a "string" can just
be a simple string literal or it could be a `castext()` object with injections from the local
scope variables, if it is a `castext()` object it needs to be wrapped in a `lambda` to ensure
that those injections get the values of the correct scope.

Here is an example of usage, from the contrib lib author side of things:

```
/**
 * A language pack is defined as a variable, so that requiring the variable evaluates
 * the definition process.
 * @require contrib_lang_packs/contrib_lang_packs_define
 */
my_lib_lang_en: contrib_lang_packs_define("my lib", "en", [
["key1", "Something something..."],
["key2", lambda([],castext("The area is {@width*height@}..."))]
]);


/**
 * You could then have a function that generates output using the lang-pack values.
 * 
 * @param[number] w, some width
 * @param[number] h, some height 
 * @return[castext] a textual fragment
 * @require contrib_lang_packs/contrib_lang_packs_get
 */
my_lib_fun(w,h) := ev(contrib_lang_packs_get("my lib", "key2"), width=w, height=h);
```

Question author could then use this as follows:
```
/* Load the lib and its basic language pack. */
stack_require("my lib", ["my_lib_fun", "my_lib_lang_en"]);

/* If this is a single language question then the logic will pick the first defined language pack.
 * If not then the matching or the first defined, if no packs are present there will be an error.
 */
my_lib_fun(1,1); /* This would return something like "This area is..." */

/* At question level one could modify the packs. Or provide versions that are not part of 
 * the original library.
 */
stack_require("contrib_lang_packs", ["contrib_lang_packs_define", "contrib_lang_packs_override"]);

/* This would change the output for a signualr key. */
contrib_lang_packs_override("my lib", "en", "key2", "Foobar");

/* This would define another language pack. */
contrib_lang_packs_define("my lib", "fi", [
["key2", lambda([],castext("Pinta-ala on {@width*height@}..."))]
]);
/* This would force the use of that language. Naturally, the system would set this to match the user. */
%_STACK_LANG: "fi";
``` 