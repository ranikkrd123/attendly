import { Card } from 'react-bootstrap';
import { ConeStriped } from 'react-bootstrap-icons';
import { useLocation } from 'react-router-dom';

const TITLES = {
    '/projects': 'Projects',
    '/performance': 'Performance',
    '/reimbursement': 'Reimbursement',
    '/settings': 'System Settings',
};

export default function ComingSoon() {
    const { pathname } = useLocation();
    const title = TITLES[pathname] || 'Module';

    return (
        <div>
            <h4 className="fw-bold mb-4">{title}</h4>
            <Card>
                <Card.Body className="text-center py-5">
                    <div className="stat-icon soft-amber mx-auto mb-3" style={{ width: 64, height: 64, fontSize: '1.8rem' }}>
                        <ConeStriped />
                    </div>
                    <h5 className="fw-semibold">{title} is coming soon</h5>
                    <p className="text-muted mb-0">
                        This module is part of the HRMS roadmap and will be available in an upcoming release.
                    </p>
                </Card.Body>
            </Card>
        </div>
    );
}
