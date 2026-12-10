(in-package :maxima)

;; ntrigloc.mac (like Maxima's own share/trigonometry/ntrig.mac) attaches
;; tellsimpafter rules to sin, cos, tan, cot, sec and csc.  Maxima's MOPP
;; refuses to treat a function that has rules as a mathematical operator, so
;; after loading those rules $constantp(cos(2)) is false, and so is, e.g.,
;; polynomialp(z^2-2*cos(2)*z+1, [z]).  The same test also guards built-in
;; operators against redefinition, so cos(x) := ... became possible.
;;
;; The functions are still Maxima's built-in simplifying operators: the rules
;; only add exact values.  Restore MOPP for exactly these six operators.

(defvar *stack-ntrigloc-operators* '(%sin %cos %tan %cot %sec %csc))

(unless (get 'mopp 'stack-ntrigloc-wrapped)
  (let ((maxima-mopp (symbol-function 'mopp)))
    (setf (symbol-function 'mopp)
          (lambda (fun)
            (or (funcall maxima-mopp fun)
                (and (member fun *stack-ntrigloc-operators* :test #'eq)
                     (get fun 'operators)
                     t)))))
  (setf (get 'mopp 'stack-ntrigloc-wrapped) t))
