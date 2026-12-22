import React from 'react'

export default function PhoneNumberInput({ onValueChange, ...props }) {
    return (
        <input
            {...props}
            type="tel"
            inputMode="numeric"
            pattern="[0-9]{11}"
            title="Enter exactly 11 digits"
            placeholder="09123456789"
            onChange={(event) => onValueChange(event.target.value.replace(/\D/g, '').slice(0, 11))}
        />
    )
}
