import { useEffect, useRef, useState } from 'react'
import axios from 'axios'

export default function useRegistrationEmail(auth, value) {
    const email = auth?.user?.user_type === 'super_admin' ? value.trim() : ''
    const enabled = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) && email.length <= 255
    const [result, setResult] = useState(null)
    const input = useRef(null)
    const nextField = useRef(null)
    const flush = useRef(null)
    const pending = enabled && result?.email !== email
    const duplicate = enabled && result?.email === email && result.exists

    useEffect(() => {
        nextField.current = null
        setResult(null)
        if (!enabled) return

        const controller = new AbortController()
        const { signal } = controller
        async function check() {
            clearTimeout(timer)
            flush.current = null
            try {
                const { data } = await axios.post('/dashboard/super-admin/users/check-email', { email }, { signal })
                if (!signal.aborted) setResult({ email, exists: data.exists })
            } catch {
                // Server-side uniqueness validation still runs on submission.
                if (!signal.aborted) setResult({ email, failed: true })
            }
        }
        const timer = setTimeout(check, 300)
        flush.current = check
        return () => {
            clearTimeout(timer)
            controller.abort()
            flush.current = null
        }
    }, [email, enabled])

    useEffect(() => {
        if (duplicate && nextField.current && document.activeElement === nextField.current) {
            input.current?.focus()
        }
    }, [duplicate])

    function blockProgress() {
        if (!duplicate && !pending) return false
        flush.current?.()
        input.current?.focus()
        return true
    }

    return {
        blockProgress,
        props: {
            ref: input,
            'aria-invalid': duplicate || undefined,
            'aria-describedby': enabled ? 'registration-email-status' : undefined,
            onBlur(event) {
                flush.current?.()
                const next = event.relatedTarget
                nextField.current = next?.matches('input, select, textarea') ? next : null
                if (duplicate && nextField.current) {
                    requestAnimationFrame(() => input.current?.focus())
                }
            },
            onKeyDown(event) {
                if (event.key === 'Tab' && !event.shiftKey && duplicate && blockProgress()) event.preventDefault()
            },
        },
        feedback: enabled && (
            <p id="registration-email-status" role="status" className="mt-1 text-xs text-red-600">
                {duplicate ? 'Email already existed' : pending ? 'Checking email...' :
                    result?.failed ? 'Email could not be checked. It will be verified on submission.' : null}
            </p>
        ),
    }
}
