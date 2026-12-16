Basic functions that other `stack_require` libraries can use to decouple logic from data.
The normal `stack_require` logic automatically includes everything that a function refers,
this set of general tools provides separate intermediaries for global scope data so
that one can simply require a "getter" and leave the loading of the data as a separate thing.

For example, imagine that we have a logic that looks at a data-set for a suitable type of
an item, i.e., using a lambda based predicate to pick the correct ones, we could have
a massive data-set that could be loaded everywhere, which might be wasting bandwith or we
could simply have segments of that big data-set that could be loaded in as needed. Basically,
if you already wrote a predicate that filters out a large portion of the big data-set you can
also just decide to only load in the segments that are likely to match that predicate and leave
others out. Naturally, you can have separate datasets for the segments, but you might have
easier time working with a combined list of structurally simillar items.

To use this in your library, you will add a requirement for these functions and define your
data-sets in the following way, in the library code:

```
/**
 * First declare that we will have a data-set of some name. And its initial value.
 * This is a necessary part of library preamble. If your library consists of multiple
 * separate logic files, make sure that the definitions are exactly the same in all
 * of them refering to the same data-set. Otherwise the initial values might depend on
 * inclusion order, note that `stack_require` drops identical preambles.
 * @require contrib_data_libs/contrib_data_define
 */
contrib_data_define("my lib data-set", []);

/** 
 * Then build some segments, use variable loading logic for them.
 * @require contrib_data_libs/contrib_data_append 
 */
my_lib_set_a : contrib_data_append("my lib data-set", [....]);

/** 
 * @require contrib_data_libs/contrib_data_append 
 */
my_lib_set_b : contrib_data_append("my lib data-set", [....]);


/** 
 * Finally, in your functions you would access that data-set with one of the many accessors.
 *
 * Some functions might actually require specific segments and they may do so. Using the normal
 * require annotations.
 *
 * @require contrib_data_libs/contrib_data_pred
 */
get_something(x) := block([%tmp],
	%tmp:contrib_data_pred("my lib data-set", lambda([x], is(f(x)=foo))),
	if length(%tmp) = 0 then return(und),
	return(%tmp[1])
);
``` 

The user of that library would then require only the set of data they feel they need, or what
the other dependencies choose to include:
```
stack_require("my lib",["get_something", "my_lib_set_b"]);
``` 


**NOTE!** this is primarily meant for read-only data, i.e., once the data has been loaded it is
not meant to be modified. The library functions are intentionally lacking of such capabilities.

**NOTE!** this library is simple in the sense of Maxima-code, but if we can fix the signatures
of these types of actions we can do compile time optimisation for the construction of the data-set
objects and thus gain performance gains not possible with direct code.