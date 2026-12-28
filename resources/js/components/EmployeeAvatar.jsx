import { useEffect, useState } from 'react';
import { employeeInitials } from '../utils/employeeInitials';
import { getEmployeePhotoUrl } from '../utils/employeePhoto';

export default function EmployeeAvatar({
    employeeId,
    name,
    firstName,
    lastName,
    hasProfilePhoto = false,
    className = 'table-avatar',
    photoVersion = 0,
    style,
}) {
    const label = employeeInitials({ name, firstName, lastName });
    const [photoUrl, setPhotoUrl] = useState(null);

    useEffect(() => {
        if (!employeeId || !hasProfilePhoto) {
            setPhotoUrl(null);
            return undefined;
        }

        let active = true;

        getEmployeePhotoUrl(employeeId)
            .then((url) => {
                if (active) setPhotoUrl(url);
            })
            .catch(() => {
                if (active) setPhotoUrl(null);
            });

        return () => {
            active = false;
        };
    }, [employeeId, hasProfilePhoto, photoVersion]);

    return (
        <span className={className} style={style} aria-hidden="true">
            {photoUrl
                ? <img src={photoUrl} alt="" className="employee-avatar-img" />
                : label}
        </span>
    );
}
