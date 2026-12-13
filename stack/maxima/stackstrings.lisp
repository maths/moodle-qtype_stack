;; Lisp helpers for stackstrings.mac.
;;
;; stackjson_quote_string(s) returns the string s as a JSON string literal: s wrapped in double quotes, with
;; backslash, double quote, backspace, tab, newline, form feed and carriage return escaped.  All other
;; characters, including other control characters and non-ASCII characters, are copied unchanged.
;; This is the string case of stackjson_stringify.  A loop over the characters in Maxima code took most of the
;; time needed to build the response of a CAS session.
;;
;; Character codes are used instead of character names such as #\Backspace and #\Page, which are not
;; portable between Lisps.  In a Lisp whose strings hold bytes (GCL), the bytes of a multi-byte UTF-8
;; character are all at least 128, so they are copied unchanged.
;;
;; Only standard Common Lisp is used.  The output was compared with the previous Maxima code on GCL, SBCL,
;; CLISP and ECL.

(defmfun $stackjson_quote_string (s)
  (unless (stringp s)
    (merror "stackjson_quote_string: the argument must be a string."))
  (with-output-to-string (out)
    (write-char #\" out)
    (loop for c across s
          do (case (char-code c)
               (34 (write-string "\\\"" out))
               (92 (write-string "\\\\" out))
               (8 (write-string "\\b" out))
               (9 (write-string "\\t" out))
               (10 (write-string "\\n" out))
               (12 (write-string "\\f" out))
               (13 (write-string "\\r" out))
               (t (write-char c out))))
    (write-char #\" out)))
