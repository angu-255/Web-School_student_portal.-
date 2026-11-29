import { useEffect, useState } from 'react';
import { Link, NavLink, Navigate, Outlet, Route, Routes, useNavigate, useSearchParams } from 'react-router-dom';
import { checkSession, fetchDashboard, fetchStudents, loginUser, logoutUser, requestPasswordReset, resetPassword } from './api';

const navItems = [
  { label: 'Dashboard', path: '/dashboard' },
  { label: 'Students', path: '/students' },
  { label: 'Attendance', path: '/attendance' },
  { label: 'Results', path: '/results' },
  { label: 'Fees', path: '/fees' },
  { label: 'Timetable', path: '/timetable' },
  { label: 'Assignments', path: '/assignments' },
  { label: 'Materials', path: '/materials' },
  { label: 'Announcements', path: '/announcements' },
];

const fallbackDashboard = {
  role: 'student',
  linkedToSchoolRecord: true,
  profile: {
    firstName: 'Nia',
    lastName: 'Achieng',
    status: 'Active',
    schoolLevel: 'Form 4',
    className: '4 South',
  },
  summary: {
    attendanceRate: 92,
    attendanceRecords: 18,
    releasedResults: 6,
    feeBalance: 12400,
    upcomingAssignments: 3,
  },
  assignments: [
    { id: 1, title: 'Biology Lab Report', subject: 'Biology', dueDate: '2026-10-18', isOpen: true },
    { id: 2, title: 'Algebra Quiz', subject: 'Mathematics', dueDate: '2026-10-19', isOpen: true },
    { id: 3, title: 'History Essay', subject: 'History', dueDate: '2026-10-22', isOpen: true },
  ],
  attendance: [
    { id: 1, attendanceDate: '2026-10-03', status: 'Present' },
    { id: 2, attendanceDate: '2026-10-04', status: 'Late' },
    { id: 3, attendanceDate: '2026-10-05', status: 'Present' },
  ],
  results: [
    { id: 1, examName: 'CAT 1', subject: 'Mathematics', score: 87, grade: 'A', termName: 'Term 1' },
    { id: 2, examName: 'CAT 1', subject: 'Biology', score: 82, grade: 'A-', termName: 'Term 1' },
  ],
  feeStatements: [
    { id: 1, month: 'October', balance: 12400, status: 'Due' },
    { id: 2, month: 'September', balance: 0, status: 'Settled' },
  ],
  timetable: [
    { id: 1, day: 'Monday', period: '08:00', subject: 'Mathematics' },
    { id: 2, day: 'Monday', period: '09:00', subject: 'English' },
  ],
  subjects: [
    { subject_name: 'Mathematics' },
    { subject_name: 'Biology' },
    { subject_name: 'English' },
  ],
  learningMaterials: [
    { title: 'Cell Structure Notes', category: 'Biology', uploaded_at: '2026-10-02' },
    { title: 'Quadratic Functions PDF', category: 'Mathematics', uploaded_at: '2026-10-01' },
  ],
  notifications: [
    { title: 'Sports Day Reminder', message: 'Please come prepared with your school Tshirt.', category: 'General', createdOn: '2026-10-07' },
    { title: 'Fee Reminder', message: 'School fees due by Friday.', category: 'Finance', createdOn: '2026-10-05' },
  ],
};

function formatCurrency(value) {
  if (value === null || value === undefined) return '—';
  return new Intl.NumberFormat('en-KE', { style: 'currency', currency: 'KES', maximumFractionDigits: 0 }).format(value);
}

function StatCard({ label, value, tone = 'primary' }) {
  return (
    <div className={`stat-card tone-${tone}`}>
      <span>{label}</span>
      <strong>{value}</strong>
    </div>
  );
}

function ProtectedRoute({ user, children }) {
  if (!user) {
    return <Navigate to="/login" replace />;
  }

  return children;
}

function AppShell({ user, onLogout }) {
  const activeLink = ({ isActive }) => `nav-link ${isActive ? 'active' : ''}`;

  return (
    <div className="app-shell">
      <aside className="sidebar">
        <div className="brand">
          <div className="brand-mark">SP</div>
          <div>
            <h2>Student Portal</h2>
            <small>{user?.actualRole || user?.role || 'Portal user'}</small>
          </div>
        </div>

        <nav className="nav-menu">
          {navItems.map((item) => (
            <NavLink key={item.path} to={item.path} className={activeLink}>
              {item.label}
              <span className="nav-arrow" aria-hidden="true" />
            </NavLink>
          ))}
        </nav>

        <div className="user-box">
          <p>{user?.name || 'Portal User'}</p>
          <small>{user?.username || user?.email || 'Signed in'}</small>
          <button className="secondary-btn" onClick={onLogout}>Sign out</button>
        </div>
      </aside>

      <main className="content-panel">
        <Outlet />
      </main>
    </div>
  );
}

function LoginPage({ onLogin }) {
  const navigate = useNavigate();
  const [role, setRole] = useState('student');
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (event) => {
    event.preventDefault();
    setLoading(true);
    setError('');

    try {
      const result = await onLogin({ role, identifier, password });
      if (result?.success) {
        navigate('/dashboard');
      }
    } catch (err) {
      setError(err.message || 'Unable to sign in.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="auth-page">
      <div className="auth-card">
        <div className="auth-header">
          <div className="brand-mark large">SP</div>
          <h1>School Student Portal</h1>
        </div>

        <form onSubmit={handleSubmit} className="auth-form">
          <label>
            Sign in as
            <select value={role} onChange={(e) => setRole(e.target.value)}>
              <option value="student">Student</option>
              <option value="admin">Admin / Staff</option>
            </select>
          </label>

          <label>
            {role === 'student' ? 'Email or username' : 'Username'}
            <input
              type="text"
              value={identifier}
              onChange={(e) => setIdentifier(e.target.value)}
              placeholder={role === 'student' ? 'student@example.com' : 'admin_user'}
              required
            />
          </label>

          <label>
            Password
            <input
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="Enter your password"
              required
            />
          </label>

          {error && <div className="error-box">{error}</div>}

          <button type="submit" className="primary-btn" disabled={loading}>
            {loading ? 'Signing in...' : 'Sign in'}
          </button>
          <Link className="auth-link" to="/forgot-password">Forgot your password?</Link>
        </form>
      </div>
    </div>
  );
}

function PasswordRecoveryPage() {
  const [searchParams] = useSearchParams();
  const token = searchParams.get('token') || '';
  const [role, setRole] = useState('student');
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const handleSubmit = async (event) => {
    event.preventDefault();
    setLoading(true);
    setError('');
    setMessage('');

    try {
      if (token) {
        if (password !== confirmation) {
          throw new Error('The passwords do not match.');
        }
        const result = await resetPassword({ token, password });
        setMessage(result.message || 'Your password has been updated.');
      } else {
        const result = await requestPasswordReset({ role, identifier });
        setMessage(result.message || 'If an active account matches those details, a reset link will be sent to the email address on file.');
      }
    } catch (requestError) {
      setError(requestError.message || 'Unable to process your request.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="auth-page">
      <div className="auth-card">
        <div className="auth-header">
          <div className="brand-mark large">SP</div>
          <h1>{token ? 'Choose a new password' : 'Reset your password'}</h1>
        </div>

        {message ? (
          <div className="recovery-result" role="status">
            <p>{message}</p>
            <Link className="auth-link" to="/login">Return to sign in</Link>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="auth-form">
            {token ? (
              <>
                <label>
                  New password
                  <input type="password" value={password} onChange={(event) => setPassword(event.target.value)} minLength={8} maxLength={128} autoComplete="new-password" required />
                </label>
                <label>
                  Confirm new password
                  <input type="password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} minLength={8} maxLength={128} autoComplete="new-password" required />
                </label>
              </>
            ) : (
              <>
                <label>
                  Account type
                  <select value={role} onChange={(event) => setRole(event.target.value)}>
                    <option value="student">Student</option>
                    <option value="admin">Admin / Staff</option>
                  </select>
                </label>
                <label>
                  Email or username
                  <input type="text" value={identifier} onChange={(event) => setIdentifier(event.target.value)} maxLength={254} autoComplete="username" required />
                </label>
              </>
            )}

            {error && <div className="error-box" role="alert">{error}</div>}
            <button type="submit" className="primary-btn" disabled={loading}>
              {loading ? 'Please wait...' : token ? 'Update password' : 'Send reset link'}
            </button>
            <Link className="auth-link" to="/login">Back to sign in</Link>
          </form>
        )}
      </div>
    </div>
  );
}

function DashboardPage({ user }) {
  const [dashboard, setDashboard] = useState(fallbackDashboard);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let ignore = false;

    const load = async () => {
      try {
        const result = await fetchDashboard();
        if (!ignore && result?.dashboard) {
          setDashboard(result.dashboard);
        }
      } catch (error) {
        if (!ignore) {
          setDashboard(fallbackDashboard);
        }
      } finally {
        if (!ignore) setLoading(false);
      }
    };

    load();
    return () => {
      ignore = true;
    };
  }, []);

  const summary = dashboard.summary || {};

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Overview</p>
          <h1>Welcome back, {user?.name || 'Student'}</h1>
        </div>
      </header>

      {loading ? <p>Loading portal summary...</p> : (
        <>
          <div className="stats-grid">
            <StatCard label="Attendance rate" value={summary.attendanceRate !== null ? `${summary.attendanceRate}%` : '—'} tone="success" />
            <StatCard label="Assigned tasks" value={summary.upcomingAssignments ?? 0} tone="info" />
            <StatCard label="Released results" value={summary.releasedResults ?? 0} tone="primary" />
            <StatCard label="Fee balance" value={formatCurrency(summary.feeBalance)} tone="warning" />
          </div>

          <div className="two-column">
            <section className="panel-card">
              <h3>Recent assignments</h3>
              <ul className="list-stack">
                {(dashboard.assignments || []).slice(0, 4).map((assignment) => (
                  <li key={assignment.id}>
                    <strong>{assignment.title}</strong>
                    <span>{assignment.subject}</span>
                    <small>Due {assignment.dueDate}</small>
                  </li>
                ))}
              </ul>
            </section>

            <section className="panel-card">
              <h3>Announcements</h3>
              <ul className="list-stack">
                {(dashboard.notifications || []).slice(0, 4).map((item) => (
                  <li key={`${item.title}-${item.createdOn}`}>
                    <strong>{item.title}</strong>
                    <span>{item.category}</span>
                    <small>{item.message}</small>
                  </li>
                ))}
              </ul>
            </section>
          </div>
        </>
      )}
    </div>
  );
}

function StudentsPage() {
  const [students, setStudents] = useState([]);

  useEffect(() => {
    let ignore = false;

    const load = async () => {
      try {
        const result = await fetchStudents();
        if (!ignore) {
          setStudents(result?.students || []);
        }
      } catch (error) {
        if (!ignore) {
          setStudents([
            { id: 1, name: 'Nia Achieng', schoolLevel: 'Form 4', className: '4 South', status: 'Active' },
            { id: 2, name: 'Daniel Otieno', schoolLevel: 'Form 3', className: '3 East', status: 'Active' },
          ]);
        }
      }
    };

    load();
    return () => { ignore = true; };
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Records</p>
          <h1>Student Directory</h1>
        </div>
      </header>

      <section className="panel-card">
        <table>
          <thead>
            <tr>
              <th>Name</th>
              <th>Class</th>
              <th>Level</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {students.map((student) => (
              <tr key={student.id ?? student.student_id ?? student.admissionNo}>
                <td>{student.name || `${student.first_name || ''} ${student.last_name || ''}`.trim()}</td>
                <td>{student.className || student.class_name || '—'}</td>
                <td>{student.schoolLevel || student.school_level || '—'}</td>
                <td><span className="badge">{student.status || 'Unknown'}</span></td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>
    </div>
  );
}

function AttendancePage() {
  const [dashboard, setDashboard] = useState(fallbackDashboard);

  useEffect(() => {
    fetchDashboard().then((result) => {
      if (result?.dashboard) setDashboard(result.dashboard);
    }).catch(() => {
      setDashboard(fallbackDashboard);
    });
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Monitoring</p>
          <h1>Attendance</h1>
        </div>
      </header>

      <section className="panel-card">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Status</th>
              <th>Term</th>
            </tr>
          </thead>
          <tbody>
            {(dashboard.attendance || []).map((record) => (
              <tr key={record.id ?? record.attendance_id}>
                <td>{record.attendanceDate || record.attendance_date}</td>
                <td><span className="badge">{record.status}</span></td>
                <td>{record.termName || 'Term 1'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>
    </div>
  );
}

function ResultsPage() {
  const [dashboard, setDashboard] = useState(fallbackDashboard);

  useEffect(() => {
    fetchDashboard().then((result) => {
      if (result?.dashboard) setDashboard(result.dashboard);
    }).catch(() => {
      setDashboard(fallbackDashboard);
    });
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Academics</p>
          <h1>Results</h1>
        </div>
      </header>

      <section className="panel-card">
        <table>
          <thead>
            <tr>
              <th>Exam</th>
              <th>Subject</th>
              <th>Score</th>
              <th>Grade</th>
            </tr>
          </thead>
          <tbody>
            {(dashboard.results || []).map((result) => (
              <tr key={result.id ?? result.result_id}>
                <td>{result.examName || result.exam_name}</td>
                <td>{result.subject}</td>
                <td>{result.score}</td>
                <td>{result.grade}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>
    </div>
  );
}

function FeesPage() {
  const [dashboard, setDashboard] = useState(fallbackDashboard);

  useEffect(() => {
    fetchDashboard().then((result) => {
      if (result?.dashboard) setDashboard(result.dashboard);
    }).catch(() => {
      setDashboard(fallbackDashboard);
    });
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Finance</p>
          <h1>Fees</h1>
        </div>
      </header>

      <section className="panel-card">
        <table>
          <thead>
            <tr>
              <th>Period</th>
              <th>Balance</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {(dashboard.feeStatements || []).map((statement) => (
              <tr key={statement.id ?? statement.fee_statement_id}>
                <td>{statement.month || statement.period || '—'}</td>
                <td>{formatCurrency(statement.balance || 0)}</td>
                <td><span className="badge">{statement.status || 'Due'}</span></td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>
    </div>
  );
}

function TimetablePage() {
  const [dashboard, setDashboard] = useState(fallbackDashboard);

  useEffect(() => {
    fetchDashboard().then((result) => {
      if (result?.dashboard) setDashboard(result.dashboard);
    }).catch(() => {
      setDashboard(fallbackDashboard);
    });
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Schedule</p>
          <h1>Timetable</h1>
        </div>
      </header>

      <section className="panel-card">
        <table>
          <thead>
            <tr>
              <th>Day</th>
              <th>Period</th>
              <th>Subject</th>
            </tr>
          </thead>
          <tbody>
            {(dashboard.timetable || []).map((item) => (
              <tr key={item.id ?? `${item.day}-${item.period}`}>
                <td>{item.day}</td>
                <td>{item.period}</td>
                <td>{item.subject}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>
    </div>
  );
}

function AssignmentsPage() {
  const [dashboard, setDashboard] = useState(fallbackDashboard);

  useEffect(() => {
    fetchDashboard().then((result) => {
      if (result?.dashboard) setDashboard(result.dashboard);
    }).catch(() => {
      setDashboard(fallbackDashboard);
    });
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Learning</p>
          <h1>Assignments</h1>
        </div>
      </header>

      <section className="panel-card">
        <ul className="list-stack big-list">
          {(dashboard.assignments || []).map((assignment) => (
            <li key={assignment.id}>
              <div>
                <strong>{assignment.title}</strong>
                <span>{assignment.subject}</span>
              </div>
              <small>{assignment.isOpen ? 'Open' : 'Closed'} • Due {assignment.dueDate}</small>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}

function MaterialsPage() {
  const [dashboard, setDashboard] = useState(fallbackDashboard);

  useEffect(() => {
    fetchDashboard().then((result) => {
      if (result?.dashboard) setDashboard(result.dashboard);
    }).catch(() => {
      setDashboard(fallbackDashboard);
    });
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Resources</p>
          <h1>Learning Materials</h1>
        </div>
      </header>

      <section className="panel-card">
        <ul className="list-stack big-list">
          {(dashboard.learningMaterials || []).map((item) => (
            <li key={`${item.title}-${item.uploaded_at}`}>
              <div>
                <strong>{item.title}</strong>
                <span>{item.category}</span>
              </div>
              <small>Uploaded {item.uploaded_at}</small>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}

function AnnouncementsPage() {
  const [dashboard, setDashboard] = useState(fallbackDashboard);

  useEffect(() => {
    fetchDashboard().then((result) => {
      if (result?.dashboard) setDashboard(result.dashboard);
    }).catch(() => {
      setDashboard(fallbackDashboard);
    });
  }, []);

  return (
    <div className="page-block">
      <header className="page-header">
        <div>
          <p className="eyebrow">Communication</p>
          <h1>Announcements</h1>
        </div>
      </header>

      <section className="panel-card">
        <ul className="list-stack big-list">
          {(dashboard.notifications || []).map((item) => (
            <li key={`${item.title}-${item.createdOn}`}>
              <div>
                <strong>{item.title}</strong>
                <span>{item.category}</span>
              </div>
              <small>{item.message}</small>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}

export default function App() {
  const [user, setUser] = useState(null);
  const [isCheckingSession, setIsCheckingSession] = useState(true);

  useEffect(() => {
    const loadSession = async () => {
      try {
        const result = await checkSession();
        if (result?.user) {
          setUser(result.user);
        }
      } catch (error) {
        setUser(null);
      } finally {
        setIsCheckingSession(false);
      }
    };

    loadSession();
  }, []);

  const handleLogin = async ({ role, identifier, password }) => {
    const result = await loginUser({ role, identifier, password });
    if (result?.success && result.user) {
      setUser(result.user);
    }
    return result;
  };

  const handleLogout = async () => {
    try {
      await logoutUser();
    } catch (error) {
      console.warn(error);
    } finally {
      setUser(null);
    }
  };

  if (isCheckingSession) {
    return <div className="loading-state">Loading portal...</div>;
  }

  return (
    <Routes>
      <Route path="/login" element={<LoginPage onLogin={handleLogin} />} />
      <Route path="/forgot-password" element={<PasswordRecoveryPage />} />
      <Route path="/reset-password" element={<PasswordRecoveryPage />} />
      <Route
        path="/"
        element={
          <ProtectedRoute user={user}>
            <AppShell user={user} onLogout={handleLogout} />
          </ProtectedRoute>
        }
      >
        <Route index element={<Navigate to="/dashboard" replace />} />
        <Route path="dashboard" element={<DashboardPage user={user} />} />
        <Route path="students" element={<StudentsPage />} />
        <Route path="attendance" element={<AttendancePage />} />
        <Route path="results" element={<ResultsPage />} />
        <Route path="fees" element={<FeesPage />} />
        <Route path="timetable" element={<TimetablePage />} />
        <Route path="assignments" element={<AssignmentsPage />} />
        <Route path="materials" element={<MaterialsPage />} />
        <Route path="announcements" element={<AnnouncementsPage />} />
      </Route>
      <Route path="*" element={<Navigate to={user ? '/dashboard' : '/login'} replace />} />
    </Routes>
  );
}
